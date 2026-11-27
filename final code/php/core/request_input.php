<?php

// Read values sent from a form, an image upload, or the app.
function read_request_data()
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST' && !empty($_POST)) {
        return $_POST;
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'multipart/form-data') !== false) {
        return $_POST;
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }

    if (stripos($contentType, 'application/json') !== false) {
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Request body is not valid JSON');
        }
        return $data;
    }

    $data = [];
    parse_str($raw, $data);
    return $data;
}

// Check whether the caller expects a JSON reply.
function request_wants_json()
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return stripos($contentType, 'application/json') !== false
        || stripos($accept, 'application/json') !== false;
}

// Label product changes as coming from the website or the app.
function request_platform()
{
    $platform = strtoupper($_SERVER['HTTP_X_CLIENT_PLATFORM'] ?? '');
    return $platform === 'MOBILE' ? 'MOBILE' : 'WEB';
}
