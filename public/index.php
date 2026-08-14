<?php

header('Content-Type: application/json');

echo json_encode([
    'success' => true,
    'message' => 'Household App API is running.',
    'data' => [
        'version' => '1.0.0'
    ]
]);
