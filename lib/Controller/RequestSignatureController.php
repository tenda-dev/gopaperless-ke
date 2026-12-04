<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2020-2024 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\FileMapper;
use OCA\Libresign\Exception\LibresignException;
use OCA\Libresign\Helper\ValidateHelper;
use OCA\Libresign\Middleware\Attribute\RequireManager;
use OCA\Libresign\Service\File\FileListService;
use OCA\Libresign\Service\FileService;
use OCA\Libresign\Service\RequesterIdentityService;
use OCA\Libresign\Service\RequestSignatureService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * @psalm-import-type LibresignNewFile from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignNewSigner from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignDetailedFile from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignDetailedFileResponse from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignActionErrorResponse from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignMessageResponse from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignFolderSettings from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignSettings from \OCA\Libresign\ResponseDefinitions
 * @psalm-import-type LibresignVisibleElement from \OCA\Libresign\ResponseDefinitions
 */
class RequestSignatureController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		protected IL10N $l10n,
		protected IUserSession $userSession,
		protected FileService $fileService,
		protected FileListService $fileListService,
		protected ValidateHelper $validateHelper,
		protected RequestSignatureService $requestSignatureService,
		protected FileMapper $fileMapper,
		protected LoggerInterface $logger,
		protected RequesterIdentityService $requesterIdentityService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Format an exception into a safe frontend response.
	 *
	 * LibresignException messages are considered user-friendly and are returned
	 * as-is. Any other exception is logged and replaced with a generic message
	 * so that internal details (SQL queries, paths, etc.) are not leaked.
	 *
	 * @template T of Http::STATUS_UNAUTHORIZED|Http::STATUS_UNPROCESSABLE_ENTITY
	 * @psalm-param T $statusCode
	 * @return DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, LibresignMessageResponse, array{}>|DataResponse<T, LibresignMessageResponse, array{}>
	 */
	private function handleRequestException(\Throwable $th, int $statusCode = Http::STATUS_UNPROCESSABLE_ENTITY): DataResponse {
		if ($th instanceof LibresignException) {
			$errorMessage = $th->getMessage();
			$decoded = json_decode($errorMessage, true);
			if (json_last_error() === JSON_ERROR_NONE && isset($decoded['errors'])) {
				$errorMessage = $decoded['errors'][0]['message'] ?? $errorMessage;
			}
			return new DataResponse(
				[
					'message' => $errorMessage,
				],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		$this->logger->error($th->getMessage(), ['exception' => $th]);
		return new DataResponse(
			[
				'message' => $this->l10n->t('An unexpected error occurred while processing the request.'),
			],
			$statusCode
		);
	}

	/**
	 * Request signature
	 *
	 * Request that a file be signed by a list of signers.
	 * Each signer in the signers array can optionally include a 'signingOrder' field
	 * to control the order of signatures when ordered signing flow is enabled.
	 * When the created entity is an envelope (`nodeType` = `envelope`),
	 * the returned `data` includes `filesCount` and `files` as a list of
	 * envelope child files.
	 *
	 * @param LibresignNewSigner[] $signers Collection of signers who must sign the document. Use identifyMethods as the canonical format. Other supported fields: displayName, description, notify, signingOrder, status
	 * @param string $name The name of file to sign
	 * @param LibresignFolderSettings $settings Settings to define how and where the file should be stored
	 * @param LibresignNewFile $file File object. Supports nodeId, url, base64 or path.
	 * @param list<LibresignNewFile> $files Multiple files to create an envelope (optional, use either file or files). Each file supports nodeId, url, base64 or path.
	 * @param string|null $callback URL that will receive a POST after the document is signed
	 * @param integer|null $status Numeric code of status * 0 - no signers * 1 - signed * 2 - pending
	 * @param string|null $signatureFlow Signature flow mode: 'parallel' or 'ordered_numeric'. If not provided, uses global configuration
	 * @return DataResponse<Http::STATUS_OK, LibresignDetailedFileResponse, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, LibresignMessageResponse|LibresignActionErrorResponse, array{}>
	 *
	 * 200: OK
	 * 422: Unauthorized
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/request-signature', requirements: ['apiVersion' => '(v1)'])]
	public function request(
		array $signers = [],
		string $name = '',
		array $settings = [],
		array $file = [],
		array $files = [],
		?string $callback = null,
		?int $status = 1,
		?string $signatureFlow = null,
		?string $requestedAs = null,
	): DataResponse {
		try {
			$user = $this->userSession->getUser();
			return $this->createSignatureRequest(
				$user,
				$file,
				$files,
				$name,
				$settings,
				$signers,
				$status,
				$callback,
				$signatureFlow,
				null,
				$requestedAs
			);
		} catch (LibresignException $e) {
			$payload = [
				'message' => $e->getMessage(),
			];

			$decoded = json_decode($e->getMessage(), true);

			if (
				json_last_error() === JSON_ERROR_NONE
				&& is_array($decoded)
			) {
				$payload['message']
					= $decoded['errors'][0]['message']
					?? $payload['message'];

				$payload['action']
					= $decoded['action']
					?? null;

				$payload['errors']
					= $decoded['errors']
					?? [];
			}

			return new DataResponse(
				$payload,
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		} catch (\Throwable $th) {
			return $this->handleRequestException($th, Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}

	/**
	 * @deprecated Use request() instead. Kept for backward compatibility.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/request-signature', requirements: ['apiVersion' => '(v1)'])]
	public function requestSignature(
		array $signers = [],
		string $name = '',
		array $settings = [],
		array $file = [],
		array $files = [],
		?string $callback = null,
		?int $status = 1,
		?string $signatureFlow = null,
		?string $requestedAs = null,
	): DataResponse {
		return $this->request($signers, $name, $settings, $file, $files, $callback, $status, $signatureFlow, $requestedAs);
	}

	/**
	 * Updates signatures data
	 *
	 * It is necessary to inform the UUID of the file and a list of signers.
	 *
	 * @param LibresignNewSigner[]|null $signers Collection of signers who must sign the document. Use identifyMethods as the canonical format.
	 * @param string|null $uuid UUID of sign request. The signer UUID is what the person receives via email when asked to sign. This is not the file UUID.
	 * @param LibresignVisibleElement[]|null $visibleElements Visible elements on document
	 * @param LibresignNewFile|array<empty>|null $file File object. Supports nodeId, url, base64 or path when creating a new request.
	 * @param integer|null $status Numeric code of status * 0 - no signers * 1 - signed * 2 - pending
	 * @param string|null $signatureFlow Signature flow mode: 'parallel' or 'ordered_numeric'. If not provided, uses global configuration
	 * @param string|null $name The name of file to sign
	 * @param LibresignFolderSettings $settings Settings to define how and where the file should be stored
	 * @param list<LibresignNewFile> $files Multiple files to create an envelope (optional, use either file or files). Each file supports nodeId, url, base64 or path.
	 * @return DataResponse<Http::STATUS_OK, LibresignDetailedFileResponse, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, LibresignMessageResponse|LibresignActionErrorResponse, array{}>
	 *
	 * 200: OK
	 * 422: Unauthorized
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'PATCH', url: '/api/{apiVersion}/request-signature', requirements: ['apiVersion' => '(v1)'])]
	public function updateSign(
		?array $signers = [],
		?string $uuid = null,
		?array $visibleElements = null,
		?array $file = [],
		?int $status = null,
		?string $signatureFlow = null,
		?string $name = null,
		array $settings = [],
		array $files = [],
		?string $requestedAs = null,
	): DataResponse {
		try {
			$user = $this->userSession->getUser();
			$signers = is_array($signers) ? $signers : [];

			if (empty($uuid)) {
				return $this->createSignatureRequest(
					$user,
					$file,
					$files,
					$name,
					$settings,
					$signers,
					$status,
					null,
					$signatureFlow,
					$visibleElements,
					$requestedAs
				);
			}

			if ($requestedAs !== null && $requestedAs !== '') {
				if ($user === null || !$this->requesterIdentityService->ownsActiveIdentity($user->getUID(), $requestedAs)) {
					throw new LibresignException($this->l10n->t('The selected requester identity is no longer available.'));
				}
			} else {
				$requestedAs = null;
			}

			$data = [
				'uuid' => $uuid,
				'file' => $file,
				'signers' => $signers,
				'userManager' => $user,
				'status' => $status,
				'visibleElements' => $visibleElements,
				'signatureFlow' => $signatureFlow,
				'name' => $name,
				'settings' => $settings,
				'requestedAs' => $requestedAs,
			];
			$this->validateHelper->validateExistingFile($data);
			$this->validateHelper->validateFileStatus($data);
			$this->validateHelper->validateIdentifySigners($data);
			if (!empty($visibleElements)) {
				$this->validateHelper->validateVisibleElements($visibleElements, $this->validateHelper::TYPE_VISIBLE_ELEMENT_PDF);
			}
			$fileEntity = $this->requestSignatureService->save($data);
			$childFiles = $this->loadChildFilesIfEnvelope($fileEntity);

			$fileData = $this->fileListService->formatFileWithChildren($fileEntity, $childFiles, $user);
			return new DataResponse($fileData, Http::STATUS_OK);
		} catch (LibresignException $e) {
			$payload = [
				'message' => $e->getMessage(),
			];

			$decoded = json_decode($e->getMessage(), true);

			if (
				json_last_error() === JSON_ERROR_NONE
				&& is_array($decoded)
			) {
				$payload['message']
					= $decoded['errors'][0]['message']
					?? $payload['message'];

				$payload['action']
					= $decoded['action']
					?? null;

				$payload['errors']
					= $decoded['errors']
					?? [];
			}

			return new DataResponse(
				$payload,
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		} catch (\Throwable $th) {
			return $this->handleRequestException($th, Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}

	/**
	 * @deprecated Use updateSign() instead. Kept for backward compatibility.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'PATCH', url: '/api/{apiVersion}/request-signature', requirements: ['apiVersion' => '(v1)'])]
	public function updateSignatureRequest(
		?array $signers = [],
		?string $uuid = null,
		?array $visibleElements = null,
		?array $file = [],
		?int $status = null,
		?string $signatureFlow = null,
		?string $name = null,
		array $settings = [],
		array $files = [],
	): DataResponse {
		return $this->updateSign($signers, $uuid, $visibleElements, $file, $status, $signatureFlow, $name, $settings, $files);
	}

	/**
	 * Internal method to handle signature request creation logic
	 * Used by both request() and updateSign() when creating new requests
	 *
	 * @return DataResponse<Http::STATUS_OK, LibresignDetailedFileResponse, array{}>
	 * @throws LibresignException
	 */
	private function createSignatureRequest(
		$user,
		array $file,
		array $files,
		string $name,
		array $settings,
		array $signers,
		?int $status,
		?string $callback,
		?string $signatureFlow,
		?array $visibleElements = null,
		?string $requestedAs = null,
	): DataResponse {
		$isEnvelope = !empty($files);

		$filesToSave = $isEnvelope ? $files : null;

		if (empty($file) && empty($files)) {
			throw new LibresignException($this->l10n->t('File or files parameter is required'));
		}

		if ($requestedAs !== null && $requestedAs !== '') {
			if ($user === null || !$this->requesterIdentityService->ownsActiveIdentity($user->getUID(), $requestedAs)) {
				throw new LibresignException($this->l10n->t('The selected requester identity is no longer available.'));
			}
		} else {
			$requestedAs = null;
		}

		$data = [
			'file' => $file,
			'name' => $name,
			'signers' => $signers,
			'status' => $status,
			'callback' => $callback,
			'userManager' => $user,
			'requestedAs' => $requestedAs,
			'signatureFlow' => $signatureFlow,
			'settings' => !empty($settings) ? $settings : ($file['settings'] ?? []),
		];

		if ($isEnvelope) {
			$data['files'] = $filesToSave;
		}

		if ($visibleElements !== null) {
			$data['visibleElements'] = $visibleElements;
		}
		$this->requestSignatureService->validateNewRequestToFile($data);

		if ($isEnvelope) {
			$result = $this->requestSignatureService->saveFiles($data);
			$fileEntity = $result['file'];
			$childFiles = $result['children'] ?? [];
		} else {
			$fileEntity = $this->requestSignatureService->save($data);
			$childFiles = $this->loadChildFilesIfEnvelope($fileEntity);
		}

		$fileData = $this->fileListService->formatFileWithChildren($fileEntity, $childFiles, $user);
		return new DataResponse($fileData, Http::STATUS_OK);
	}

	/**
	 * Delete sign request
	 *
	 * You can only request exclusion as any sign
	 *
	 * @param integer $fileId LibreSign file ID
	 * @param integer $signRequestId The sign request id
	 * @return DataResponse<Http::STATUS_OK, LibresignMessageResponse, array{}>|DataResponse<Http::STATUS_UNAUTHORIZED, LibresignMessageResponse, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, LibresignMessageResponse|LibresignActionErrorResponse, array{}>
	 *
	 * 200: OK
	 * 401: Failed
	 * 422: Failed
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'DELETE', url: '/api/{apiVersion}/sign/file_id/{fileId}/{signRequestId}', requirements: ['apiVersion' => '(v1)'])]
	public function deleteOneRequestSignatureUsingFileId(int $fileId, int $signRequestId): DataResponse {
		try {
			$data = [
				'userManager' => $this->userSession->getUser(),
				'file' => [
					'fileId' => $fileId
				]
			];
			$this->validateHelper->validateExistingFile($data);
			$this->validateHelper->validateIsSignerOfFile($signRequestId, $fileId);
			$this->requestSignatureService->unassociateToUser($fileId, $signRequestId);
		} catch (\Throwable $th) {
			return $this->handleRequestException($th, Http::STATUS_UNAUTHORIZED);
		}
		return new DataResponse(
			[
				'message' => $this->l10n->t('Success')
			],
			Http::STATUS_OK
		);
	}

	/**
	 * @deprecated Use deleteOneRequestSignatureUsingFileId() instead. Kept for backward compatibility.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'DELETE', url: '/api/{apiVersion}/sign/file_id/{fileId}/{signRequestId}', requirements: ['apiVersion' => '(v1)'])]
	public function removeSigner(int $fileId, int $signRequestId): DataResponse {
		return $this->deleteOneRequestSignatureUsingFileId($fileId, $signRequestId);
	}

	/**
	 * Delete sign request
	 * try {
	 * $data = [
	 * 'userManager' => $this->userSession->getUser(),
	 * 'file' => [
	 * 'fileId' => $fileId
	 * ]
	 * ];
	 * $this->validateHelper->validateExistingFile($data);
	 * $this->validateHelper->validateIsSignerOfFile($signRequestId, $fileId);
	 * $this->requestSignatureService->unassociateToUser($fileId, $signRequestId);
	 * } catch (\Throwable $th) {
	 * return $this->handleRequestException($th, Http::STATUS_UNAUTHORIZED);
	 * }
	 * return new DataResponse(
	 * [
	 * 'message' => $this->l10n->t('Success')
	 * ],
	 * Http::STATUS_OK
	 * );
	 * }
	 *
	 * /**
	 * Delete sign request
	 *
	 * You can only request exclusion as any sign
	 *
	 * @param integer $fileId LibreSign file ID
	 * @return DataResponse<Http::STATUS_OK, LibresignMessageResponse, array{}>|DataResponse<Http::STATUS_UNAUTHORIZED, LibresignMessageResponse, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, LibresignMessageResponse|LibresignActionErrorResponse, array{}>
	 *
	 * 200: OK
	 * 401: Failed
	 * 422: Failed
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'DELETE', url: '/api/{apiVersion}/sign/file_id/{fileId}', requirements: ['apiVersion' => '(v1)'])]
	public function deleteAllRequestSignatureUsingFileId(int $fileId): DataResponse {
		try {
			$data = [
				'userManager' => $this->userSession->getUser(),
				'file' => [
					'fileId' => $fileId
				]
			];
			$this->validateHelper->validateExistingFile($data);
			$this->requestSignatureService->deleteRequestSignature($data);
		} catch (\Throwable $th) {
			return $this->handleRequestException($th, Http::STATUS_UNAUTHORIZED);
		}
		return new DataResponse(
			[
				'message' => $this->l10n->t('Success')
			],
			Http::STATUS_OK
		);
	}

	/**
	 * @deprecated Use deleteAllRequestSignatureUsingFileId() instead. Kept for backward compatibility.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequireManager]
	#[OpenAPI(tags: ['signing'])]
	#[ApiRoute(verb: 'DELETE', url: '/api/{apiVersion}/sign/file_id/{fileId}', requirements: ['apiVersion' => '(v1)'])]
	public function deleteSignatureRequest(int $fileId): DataResponse {
		return $this->deleteAllRequestSignatureUsingFileId($fileId);
	}

	private function loadChildFilesIfEnvelope($fileEntity): array {
		return $fileEntity->getParentFileId() === null || $fileEntity->isEnvelope()
			? $this->fileMapper->getChildrenFiles($fileEntity->getId())
			: [];
	}
}
