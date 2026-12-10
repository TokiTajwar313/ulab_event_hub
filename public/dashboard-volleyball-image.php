<?php
$source = 'C:\\Users\\DELL\\AppData\\Roaming\\Code\\agentSessionData\\7d41838b-4908-4baa-b2ee-78d4c27a42ea\\attachments\\be49440f-af27-4c1e-a8e7-823e56266a8a\\Pasted Image.png';
$destination = __DIR__ . '/uploads/volleyball/dashboard-volleyball.png';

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
