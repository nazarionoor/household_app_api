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
    $token = isset($body['token']) ? trim((string) $body['token']) : '';

    if ($token === '') {
        sendErrorResponse('token is required.', 422);
    }

    $tokenHash = hash('sha256', $token);

    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'SELECT
            INV.HO_INV_ID,
            INV.HO_INV_HOUSEHOLD_ID,
            INV.HO_INV_INVITED_EMAIL,
            INV.HO_INV_ROLE,
            INV.HO_INV_STATUS,
            INV.HO_INV_EXPIRES_AT,
            US.US_EMAIL
         FROM ho_invitations INV
         INNER JOIN us_users US
            ON US.US_ID = :userId
         WHERE INV.HO_INV_TOKEN_HASH = :tokenHash
         LIMIT 1
         FOR UPDATE'
    );

    $statement->execute([
        ':tokenHash' => $tokenHash,
        ':userId' => $userId
    ]);

    $invitation = $statement->fetch();

    if (!$invitation) {
        $pdo->rollBack();
        sendErrorResponse('Invitation not found.', 404);
    }

    if ($invitation['HO_INV_STATUS'] !== 'pending') {
        $pdo->rollBack();
        sendErrorResponse('Invitation is not pending.', 409, [
            'status' => $invitation['HO_INV_STATUS']
        ]);
    }

    if (strtotime($invitation['HO_INV_EXPIRES_AT']) < time()) {
        $expireStatement = $pdo->prepare(
            'UPDATE ho_invitations
             SET HO_INV_STATUS = "expired"
             WHERE HO_INV_ID = :invitationId'
        );

        $expireStatement->execute([
            ':invitationId' => (int) $invitation['HO_INV_ID']
        ]);

        $pdo->commit();
        sendErrorResponse('Invitation has expired.', 410);
    }

    $invitedEmail = $invitation['HO_INV_INVITED_EMAIL'];
    $loggedInEmail = $invitation['US_EMAIL'];

    if ($invitedEmail !== null && $invitedEmail !== '' && strcasecmp($invitedEmail, $loggedInEmail) !== 0) {
        $pdo->rollBack();
        sendErrorResponse('This invitation was created for a different email address.', 403);
    }

    $membershipStatement = $pdo->prepare(
        'SELECT UH_ID
         FROM uh_user_households
         WHERE UH_USER_ID = :userId
           AND UH_HOUSEHOLD_ID = :householdId
         LIMIT 1'
    );

    $membershipStatement->execute([
        ':userId' => $userId,
        ':householdId' => (int) $invitation['HO_INV_HOUSEHOLD_ID']
    ]);

    $existingMembership = $membershipStatement->fetch();

    if ($existingMembership) {
        $updateMembershipStatement = $pdo->prepare(
            'UPDATE uh_user_households
             SET UH_ROLE = :role,
                 UH_IS_ACTIVE = 1
             WHERE UH_ID = :membershipId'
        );

        $updateMembershipStatement->execute([
            ':role' => $invitation['HO_INV_ROLE'],
            ':membershipId' => (int) $existingMembership['UH_ID']
        ]);
    } else {
        $insertMembershipStatement = $pdo->prepare(
            'INSERT INTO uh_user_households (
                UH_USER_ID,
                UH_HOUSEHOLD_ID,
                UH_ROLE,
                UH_IS_ACTIVE,
                UH_CREATED_AT
            ) VALUES (
                :userId,
                :householdId,
                :role,
                1,
                NOW()
            )'
        );

        $insertMembershipStatement->execute([
            ':userId' => $userId,
            ':householdId' => (int) $invitation['HO_INV_HOUSEHOLD_ID'],
            ':role' => $invitation['HO_INV_ROLE']
        ]);
    }

    $acceptStatement = $pdo->prepare(
        'UPDATE ho_invitations
         SET HO_INV_STATUS = "accepted",
             HO_INV_ACCEPTED_BY = :userId,
             HO_INV_ACCEPTED_AT = NOW()
         WHERE HO_INV_ID = :invitationId'
    );

    $acceptStatement->execute([
        ':userId' => $userId,
        ':invitationId' => (int) $invitation['HO_INV_ID']
    ]);

    $pdo->commit();

    sendJsonResponse(true, 'Invitation accepted.', [
        'householdId' => (int) $invitation['HO_INV_HOUSEHOLD_ID'],
        'role' => $invitation['HO_INV_ROLE']
    ]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    sendErrorResponse('Could not accept invitation.', 500, [
        'error' => $exception->getMessage()
    ]);
}
