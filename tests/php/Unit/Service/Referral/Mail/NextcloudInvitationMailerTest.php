<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral\Mail;

use OCA\Libresign\Service\Referral\Mail\InvitationMessage;
use OCA\Libresign\Service\Referral\Mail\NextcloudInvitationMailer;
use OCP\IL10N;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The message is built and offered to a mocked IMailer. This checks our
 * addressing, escaping and failure handling; it does not prove an SMTP server
 * (Mailpit) received anything.
 */
final class NextcloudInvitationMailerTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private IMailer&MockObject $mailer;
	private IMessage&MockObject $message;
	private IEMailTemplate&MockObject $template;
	private NextcloudInvitationMailer $service;
	/** @var array<string, mixed> */
	private array $captured = [];

	public function setUp(): void {
		parent::setUp();
		$this->captured = ['body' => [], 'buttons' => []];
		$this->mailer = $this->createMock(IMailer::class);
		$this->message = $this->createMock(IMessage::class);
		$this->template = $this->createMock(IEMailTemplate::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $params = []) => vsprintf($text, $params));

		$this->mailer->method('createMessage')->willReturn($this->message);
		$this->mailer->method('createEMailTemplate')->willReturn($this->template);
		$this->message->method('setTo')->willReturnCallback(function (array $to) {
			$this->captured['to'] = $to;

			return $this->message;
		});
		$this->template->method('setSubject')->willReturnCallback(function (string $subject) {
			$this->captured['subject'] = $subject;
		});
		$this->template->method('addBodyText')->willReturnCallback(function (string $html, $plain = false) {
			$this->captured['body'][] = [$html, $plain];
		});
		$this->template->method('addBodyButton')->willReturnCallback(function (string $text, string $url) {
			$this->captured['buttons'][] = [$text, $url];
		});
		$this->service = new NextcloudInvitationMailer($this->mailer, $l10n);
	}

	private function message(string $email = 'bob@example.test', string $name = 'Bob', string $inviter = 'Alice A', string $campaign = 'Launch'): InvitationMessage {
		return new InvitationMessage($email, $name, $inviter, $campaign, 'https://example.test/p/ref/RAW');
	}

	public function testItSendsOneMessageToExactlyTheRecipientWithTheLink(): void {
		$this->mailer->method('validateMailAddress')->willReturn(true);
		$this->mailer->expects($this->once())->method('send')->with($this->message)->willReturn([]);
		$this->message->expects($this->once())->method('useTemplate')->with($this->template);

		$this->service->send($this->message());

		$this->assertSame(['bob@example.test' => 'Bob'], $this->captured['to']);
		$this->assertSame('Alice A invited you to GoPaperless', $this->captured['subject']);
		$this->assertSame([['Accept invitation', 'https://example.test/p/ref/RAW']], $this->captured['buttons']);
		$this->assertStringContainsString('Launch', $this->captured['body'][0][1]);
	}

	public function testTheEmailAddressStandsInWhenThereIsNoName(): void {
		$this->mailer->method('validateMailAddress')->willReturn(true);
		$this->mailer->method('send')->willReturn([]);

		$this->service->send($this->message(name: '  '));

		$this->assertSame(['bob@example.test' => 'bob@example.test'], $this->captured['to']);
	}

	public function testAnInvalidAddressIsRefusedBeforeAnythingIsBuiltOrSent(): void {
		$this->mailer->method('validateMailAddress')->with('nope')->willReturn(false);
		$this->mailer->expects($this->never())->method('createMessage');
		$this->mailer->expects($this->never())->method('send');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->send($this->message('nope'));
	}

	public function testARecipientTheTransportReportsAsFailedIsNotAHandoff(): void {
		$this->mailer->method('validateMailAddress')->willReturn(true);
		$this->mailer->method('send')->willReturn(['bob@example.test']);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('rejected');
		$this->service->send($this->message());
	}

	public function testATransportExceptionPropagates(): void {
		$this->mailer->method('validateMailAddress')->willReturn(true);
		$this->mailer->method('send')->willThrowException(new \Exception('smtp down'));

		$this->expectExceptionMessage('smtp down');
		$this->service->send($this->message());
	}

	public function testDynamicTextIsEscapedInHtmlAndRawInPlainText(): void {
		$this->mailer->method('validateMailAddress')->willReturn(true);
		$this->mailer->method('send')->willReturn([]);

		$this->service->send($this->message(inviter: '<b>Al</b>', campaign: 'A & "B"'));

		[$html, $plain] = $this->captured['body'][0];
		$this->assertStringNotContainsString('<b>', $html);
		$this->assertStringContainsString('&lt;b&gt;Al&lt;/b&gt;', $html);
		$this->assertStringContainsString('&amp;', $html);
		$this->assertStringContainsString('<b>Al</b>', $plain);
	}

	public function testLineBreaksCannotInjectHeadersThroughNames(): void {
		$this->mailer->method('validateMailAddress')->willReturn(true);
		$this->mailer->method('send')->willReturn([]);

		$this->service->send($this->message(name: "Bob\r\nBcc: evil@example.test", inviter: "Al\nSubject: x"));

		$this->assertStringNotContainsString("\n", $this->captured['subject']);
		$this->assertStringNotContainsString("\r", (string)array_values($this->captured['to'])[0]);
		$this->assertCount(1, $this->captured['to']);
	}
}
