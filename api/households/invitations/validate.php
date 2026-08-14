<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/request.php';

applyCorsHeaders();
handleOptionsRequest();
requireGetMethod();

try {
    $pdo = getDatabaseConnection();
    $token = isset($_GET['token']) ? trim((string) $_GET['token']) : '';

    if ($token === '') {
        sendErrorResponse('token is required.', 422);
    }

    $tokenHash = hash('sha256', $token);

    $statement = $pdo->prepare(
        'SELECT
            INV.HO_INV_ID,
            INV.HO_INV_INVITED_EMAIL,
            INV.HO_INV_ROLE,
            INV.HO_INV_STATUS,
            INV.HO_INV_EXPIRES_AT,
            INV.HO_INV_CREATED_AT,
            HO.HO_ID,
            HO.HO_NAME,
            US.US_ID,
            US.US_EMAIL
         FROM ho_invitations INV
         INNER JOIN ho_households HO
            ON HO.HO_ID = INV.HO_INV_HOUSEHOLD_ID
         INNER JOIN us_users US
            ON US.US_ID = INV.HO_INV_CREATED_BY
         WHERE INV.HO_INV_TOKEN_HASH = :tokenHash
         LIMIT 1'
    );

    $statement->execute([
        ':tokenHash' => $tokenHash
    ]);

    $invitation = $statement->fetch();

    if (!$invitation) {
        sendErrorResponse('Invitation not found.', 404);
    }

    if ($invitation['HO_INV_STATUS'] !== 'pending') {
        sendErrorResponse('Invitation is not pending.', 409, [
            'status' => $invitation['HO_INV_STATUS']
        ]);
    }

    if (strtotime($invitation['HO_INV_EXPIRES_AT']) < time()) {
        $updateStatement = $pdo->prepare(
            'UPDATE ho_invitations
             SET HO_INV_STATUS = "expired"
             WHERE HO_INV_ID = :invitationId'
        );

        $updateStatement->execute([
            ':invitationId' => (int) $invitation['HO_INV_ID']
        ]);

        sendErrorResponse('Invitation has expired.', 410);
    }

    sendJsonResponse(true, 'Invitation is valid.', [
        'invitationId' => (int) $invitation['HO_INV_ID'],
        'householdId' => (int) $invitation['HO_ID'],
        'householdName' => $invitation['HO_NAME'],
        'invitedEmail' => $invitation['HO_INV_INVITED_EMAIL'],
        'role' => $invitation['HO_INV_ROLE'],
        'expiresAt' => $invitation['HO_INV_EXPIRES_AT'],
        'createdByUserId' => (int) $invitation['US_ID'],
        'createdByEmail' => $invitation['US_EMAIL']
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not validate invitation.', 500, [
        'error' => $exception->getMessage()
    ]);
}
