<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/request.php';
require_once __DIR__ . '/../../middleware/auth.php';

applyCorsHeaders();
handleOptionsRequest();
requirePostMethod();

try {
    $pdo = getDatabaseConnection();
    $config = getAppConfig();
    $userId = getAuthenticatedUserId($pdo);
    $body = getJsonRequestBody();

    $householdId = isset($body['householdId']) ? (int) $body['householdId'] : 0;
    $invitedEmail = isset($body['invitedEmail']) ? trim((string) $body['invitedEmail']) : null;
    $role = isset($body['role']) ? trim((string) $body['role']) : 'member';

    $allowedRoles = ['admin', 'member'];

    if ($householdId <= 0) {
        sendErrorResponse('householdId is required.', 422);
    }

    if ($invitedEmail !== null && $invitedEmail !== '' && !filter_var($invitedEmail, FILTER_VALIDATE_EMAIL)) {
        sendErrorResponse('Invalid invitedEmail.', 422);
    }

    if (!in_array($role, $allowedRoles, true)) {
        sendErrorResponse('Invalid role.', 422);
    }

    $permissionStatement = $pdo->prepare(
        'SELECT UH_ID
         FROM uh_user_households
         WHERE UH_USER_ID = :userId
           AND UH_HOUSEHOLD_ID = :householdId
           AND UH_IS_ACTIVE = 1
           AND UH_ROLE IN ("admin", "owner")
         LIMIT 1'
    );

    $permissionStatement->execute([
        ':userId' => $userId,
        ':householdId' => $householdId
    ]);

    if (!$permissionStatement->fetch()) {
        sendErrorResponse('You do not have permission to invite members to this household.', 403);
    }

    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $expiresDays = isset($config['invitationExpiresDays']) ? (int) $config['invitationExpiresDays'] : 7;

    $expiresAtDate = new DateTimeImmutable('now');
    $expiresAtDate = $expiresAtDate->modify('+' . $expiresDays . ' days');
    $expiresAt = $expiresAtDate->format('Y-m-d H:i:s');

    $insertStatement = $pdo->prepare(
        'INSERT INTO ho_invitations (
            HO_INV_HOUSEHOLD_ID,
            HO_INV_INVITED_EMAIL,
            HO_INV_TOKEN_HASH,
            HO_INV_ROLE,
            HO_INV_STATUS,
            HO_INV_EXPIRES_AT,
            HO_INV_CREATED_BY
        ) VALUES (
            :householdId,
            :invitedEmail,
            :tokenHash,
            :role,
            "pending",
            :expiresAt,
            :createdBy
        )'
    );

    $insertStatement->execute([
        ':householdId' => $householdId,
        ':invitedEmail' => $invitedEmail !== '' ? $invitedEmail : null,
        ':tokenHash' => $tokenHash,
        ':role' => $role,
        ':expiresAt' => $expiresAt,
        ':createdBy' => $userId
    ]);

    $frontendUrl = rtrim((string) $config['frontendUrl'], '/');
    $inviteLink = $frontendUrl . '/accept-invitation?token=' . urlencode($rawToken);

    sendJsonResponse(true, 'Invitation link created.', [
        'invitationId' => (int) $pdo->lastInsertId(),
        'inviteLink' => $inviteLink,
        'token' => $rawToken,
        'expiresAt' => $expiresAt
    ], 201);
} catch (Throwable $exception) {
    sendErrorResponse('Could not create invitation.', 500, [
        'error' => $exception->getMessage()
    ]);
}
