<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_middleware.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendJsonResponse(false, 'Method not allowed.', [], 405);
}

$user = requireAuth($pdo);

$householdId = isset($_GET['householdId']) ? (int) $_GET['householdId'] : 0;

if ($householdId <= 0) {
    $householdId = (int) $user['US_PRIMARY_HOUSEHOLD_ID'];
}

if ($householdId <= 0) {
    sendJsonResponse(false, 'No household selected.', [], 422);
}

requireHouseholdAccess($pdo, (int) $user['AT_USER_ID'], $householdId);

$householdQuery = "
    SELECT HO_ID, HO_NAME
    FROM ho_households
    WHERE HO_ID = :householdId
    LIMIT 1
";

$householdStatement = $pdo->prepare($householdQuery);
$householdStatement->execute([
    ':householdId' => $householdId
]);

$household = $householdStatement->fetch();

if (!$household) {
    sendJsonResponse(false, 'Household not found.', [], 404);
}

$householdsQuery = "
    SELECT 
        ho_households.HO_ID,
        ho_households.HO_NAME,
        uh_user_households.UH_ROLE
    FROM uh_user_households
    INNER JOIN ho_households
        ON ho_households.HO_ID = uh_user_households.UH_HOUSEHOLD_ID
    WHERE uh_user_households.UH_USER_ID = :userId
    AND uh_user_households.UH_IS_ACTIVE = 1
    ORDER BY ho_households.HO_NAME ASC
";

$householdsStatement = $pdo->prepare($householdsQuery);
$householdsStatement->execute([
    ':userId' => $user['AT_USER_ID']
]);

$households = $householdsStatement->fetchAll();

$cards = [
    [
        'key' => 'calendar',
        'title' => 'Calendar',
        'description' => 'Family appointments and shared events.',
        'imagePath' => 'uploads/dashboard/calendar.png',
        'route' => '/calendar',
        'apiEndpoint' => '/api/calendar/list_events.php'
    ],
    [
        'key' => 'expenses',
        'title' => 'Expenses',
        'description' => 'Track household and family expenses.',
        'imagePath' => 'uploads/dashboard/expenses.png',
        'route' => '/expenses',
        'apiEndpoint' => '/api/expenses/list_expenses.php'
    ],
    [
        'key' => 'gallery',
        'title' => 'Gallery',
        'description' => 'Shared pictures and documents.',
        'imagePath' => 'uploads/dashboard/gallery.png',
        'route' => '/gallery',
        'apiEndpoint' => '/api/gallery/list_folders.php'
    ],
    [
        'key' => 'groceries',
        'title' => 'Groceries',
        'description' => 'Next list and concluded items.',
        'imagePath' => 'uploads/dashboard/groceries.png',
        'route' => '/groceries',
        'apiEndpoint' => '/api/groceries/list_items.php'
    ],
    [
        'key' => 'subscriptions',
        'title' => 'Subscriptions',
        'description' => 'Recurring bills and renewals.',
        'imagePath' => 'uploads/dashboard/subscriptions.png',
        'route' => '/subscriptions',
        'apiEndpoint' => '/api/subscriptions/list_subscriptions.php'
    ]
];

sendJsonResponse(true, 'Dashboard loaded successfully.', [
    'user' => [
        'id' => (int) $user['AT_USER_ID'],
        'firstName' => $user['US_FIRST_NAME'],
        'lastName' => $user['US_LAST_NAME'],
        'email' => $user['US_EMAIL']
    ],
    'selectedHousehold' => [
        'id' => (int) $household['HO_ID'],
        'name' => $household['HO_NAME']
    ],
    'availableHouseholds' => array_map(function ($householdItem) {
        return [
            'id' => (int) $householdItem['HO_ID'],
            'name' => $householdItem['HO_NAME'],
            'role' => $householdItem['UH_ROLE']
        ];
    }, $households),
    'cards' => $cards
]);
