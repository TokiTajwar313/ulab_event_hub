<?php
$source = 'C:\\Users\\DELL\\AppData\\Roaming\\Code\\agentSessionData\\7d41838b-4908-4baa-b2ee-78d4c27a42ea\\attachments\\b7302fea-70b1-46ef-94fe-8e98cca5b3cd\\Pasted Image.png';
$destination = __DIR__ . '/uploads/carrom/dashboard-carrom.png';

if (is_file($destination)) {
    $image = $destination;
} elseif (is_file($source)) {
    if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0755, true)) {
        http_response_code(404);
        exit;
    }
    if (@copy($source, $destination)) {
        $image = $destination;
    } else {
        $image = $source;
    }
} else {
    http_response_code(404);
    exit;
}

header('Content-Type: image/png');
header('Cache-Control: public, max-age=86400');
readfile($image);
