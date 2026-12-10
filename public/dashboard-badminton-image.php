<?php
$source = 'C:\\Users\\DELL\\AppData\\Roaming\\Code\\agentSessionData\\7d41838b-4908-4baa-b2ee-78d4c27a42ea\\attachments\\da7a98aa-a1c2-43c8-b551-5f607843c0c7\\Pasted Image.png';
$destination = __DIR__ . '/uploads/badminton/dashboard-badminton.png';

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
