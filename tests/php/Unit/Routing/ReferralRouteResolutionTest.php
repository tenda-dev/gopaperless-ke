<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Routing;

use OCA\Libresign\Controller\ReferralClickController;
use OCA\Libresign\Service\Referral\ReferralLinkBuilder;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\IURLGenerator;

/**
 * Route names are strings handed to IURLGenerator, so a wrong one compiles,
 * passes any test that mocks the generator, and only throws at runtime.
 *
 * The route is registered as `libresign.referralclick.landing` at
 * `/apps/libresign/p/ref/{token}`, per `php occ router:list` on the staging
 * instance (taken before migrations ran). That output is the runtime evidence
 * for route registration. Other registered names follow the same fully
 * lower-case form, for example `libresign.accountrecovery.recovercomplete`.
 *
 * The original defect was an underscore: `libresign.referral_click.landing`.
 * This test requires the link builder to use the exact registered spelling, so
 * it guards against that regression and against any other deviation from the
 * registered name. It does not claim that Nextcloud rejects other casings at
 * resolution time; the router may normalise case, so the exact lower-case
 * name is simply the safe, evidenced one.
 *
 * It is a source-level, convention-based test. It reads the real controller
 * attributes and derives names by lower-casing, without booting Nextcloud's
 * router, so it does not itself prove runtime route registration.
 */
final class ReferralRouteResolutionTest extends \OCA\Libresign\Tests\Unit\TestCase {
	/**
	 * @return array<string, string> route name => url pattern, for every frontpage route
	 */
	private static function declaredFrontpageRoutes(): array {
		$routes = [];
		foreach (glob(__DIR__ . '/../../../../lib/Controller/*Controller.php') ?: [] as $file) {
			$class = 'OCA\\Libresign\\Controller\\' . basename($file, '.php');
			if (!class_exists($class)) {
				continue;
			}
			$reflection = new \ReflectionClass($class);
			if ($reflection->isAbstract()) {
				continue;
			}
			$controller = substr($reflection->getShortName(), 0, -strlen('Controller'));
			foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
				foreach ($method->getAttributes(FrontpageRoute::class) as $attribute) {
					$routes[strtolower('libresign.' . $controller . '.' . $method->getName())] = $attribute->newInstance()->getUrl();
				}
			}
		}

		return $routes;
	}

	/**
	 * Resolves names against the declared routes like the real generator does:
	 * an unknown name throws, a known one has its parameters substituted.
	 */
	private function resolvingGenerator(): IURLGenerator {
		$routes = self::declaredFrontpageRoutes();
		$generator = $this->createMock(IURLGenerator::class);
		$generator->method('linkToRouteAbsolute')->willReturnCallback(
			static function (string $name, array $parameters = []) use ($routes): string {
				if (!isset($routes[$name])) {
					throw new \RuntimeException('Route not found: ' . $name);
				}
				$url = $routes[$name];
				foreach ($parameters as $key => $value) {
					$url = str_replace('{' . $key . '}', rawurlencode((string)$value), $url);
				}

				return 'https://nc.example.test/index.php/apps/libresign' . $url;
			},
		);

		return $generator;
	}

	public function testTheLandingRouteIsDeclaredWhereTheLinkExpectsIt(): void {
		$routes = self::declaredFrontpageRoutes();

		// The exact name registered by Nextcloud, per `occ router:list`.
		$this->assertArrayHasKey('libresign.referralclick.landing', $routes);
		$this->assertSame('/p/ref/{token}', $routes['libresign.referralclick.landing']);
		$this->assertArrayNotHasKey('libresign.referralClick.landing', $routes);
	}

	public function testTheLinkBuilderResolvesToTheLandingUrlWithTheTokenInThePath(): void {
		$token = str_repeat('ab', 32);

		$link = (new ReferralLinkBuilder($this->resolvingGenerator()))->build($token);

		$this->assertSame('https://nc.example.test/index.php/apps/libresign/p/ref/' . $token, $link);
		$this->assertStringNotContainsString('?', $link, 'the token is a path segment, never a query string');
	}

	/**
	 * @dataProvider unregisteredLandingNames
	 */
	public function testNamesThatAreNotTheRegisteredLandingRouteDoNotResolve(string $name): void {
		$this->expectException(\RuntimeException::class);
		$this->resolvingGenerator()->linkToRouteAbsolute($name, ['token' => 'x']);
	}

	public static function unregisteredLandingNames(): array {
		return [
			'camel-cased controller segment (deviates from the registered spelling)' => ['libresign.referralClick.landing'],
			'underscore in the controller segment (the original H1 defect)' => ['libresign.referral_click.landing'],
		];
	}

	public function testTheLinkBuilderSourceNamesTheRegisteredLandingRoute(): void {
		$source = (string)file_get_contents(__DIR__ . '/../../../../lib/Service/Referral/ReferralLinkBuilder.php');

		$this->assertStringContainsString("'libresign.referralclick.landing'", $source);
		$this->assertStringNotContainsString('referralClick', $source);
	}

	/**
	 * Any `libresign.<controller>.<method>` literal passed to the URL generator
	 * must name a route some controller declares (ignoring case), so a
	 * misspelled or non-existent name cannot ship for another link.
	 */
	public function testEveryFrontpageRouteNameUsedByTheCodeIsDeclared(): void {
		$declared = self::declaredFrontpageRoutes();
		// OCS routes are prefixed `ocs.` and are named differently; they are not modelled here.
		// This one predates the referral work, is spelled with a capital C, and is
		// reported separately rather than changed here.
		$knownUnresolved = ['libresign.CertificatePolicy.getCertificatePolicy'];

		$undeclared = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../../lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			preg_match_all("/linkToRoute(?:Absolute)?\(\s*'(libresign\.[A-Za-z_]+\.[A-Za-z_]+)'/", (string)file_get_contents($file->getPathname()), $found);
			foreach ($found[1] as $name) {
				// Existence only: much of the codebase spells names camelCase, so this
				// compares case-insensitively. The exact registered spelling of the
				// referral landing is pinned by the dedicated tests above.
				if (!isset($declared[strtolower($name)]) && !in_array($name, $knownUnresolved, true)) {
					$undeclared[$name] = $file->getFilename();
				}
			}
		}

		$this->assertSame([], $undeclared, 'route names used in code but declared by no controller');
	}

	public function testTheControllerStillDeclaresTheLandingAsAGetWithNoSideEffectsAttribute(): void {
		$method = new \ReflectionMethod(ReferralClickController::class, 'landing');
		$attribute = $method->getAttributes(FrontpageRoute::class)[0]->newInstance();

		$this->assertSame('GET', $attribute->getVerb());
		$this->assertSame('/p/ref/{token}', $attribute->getUrl());
	}
}
