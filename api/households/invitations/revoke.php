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
    $userId = getAuthenticatedUserId($pdo);
    $body = getJsonRequestBody();
    $invitationId = isset($body['invitationId']) ? (int) $body['invitationId'] : 0;

    if ($invitationId <= 0) {
        sendErrorResponse('invitationId is required.', 422);
    }

    $statement = $pdo->prepare(
        'SELECT
            INV.HO_INV_ID,
            INV.HO_INV_HOUSEHOLD_ID,
            INV.HO_INV_STATUS
         FROM ho_invitations INV
         INNER JOIN us_households USHO
            ON USHO.US_HO_HOUSEHOLD_ID = INV.HO_INV_HOUSEHOLD_ID
         WHERE INV.HO_INV_ID = :invitationId
           AND USHO.US_HO_USER_ID = :userId
           AND USHO.US_HO_STATUS = "active"
           AND USHO.US_HO_ROLE IN ("admin", "owner")
         LIMIT 1'
    );

    $statement->execute([
        ':invitationId' => $invitationId,
        ':userId' => $userId
    ]);

    $invitation = $statement->fetch();

    if (!$invitation) {
        sendErrorResponse('Invitation not found or permission denied.', 404);
    }

    if ($invitation['HO_INV_STATUS'] !== 'pending') {
        sendErrorResponse('Only pending invitations can be revoked.', 409);
    }

    $updateStatement = $pdo->prepare(
        'UPDATE ho_invitations
         SET HO_INV_STATUS = "revoked"
         WHERE HO_INV_ID = :invitationId'
    );

    $updateStatement->execute([
        ':invitationId' => $invitationId
    ]);

    sendJsonResponse(true, 'Invitation revoked.', [
        'invitationId' => $invitationId
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not revoke invitation.', 500, [
        'error' => $exception->getMessage()
    ]);
}
