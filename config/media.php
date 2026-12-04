<?php

return [
    // Image sizes generated for every uploaded image (WebP). Width in pixels.
    'sizes' => ['small' => 320, 'medium' => 800, 'large' => 1600],

    // Make thumbnails during the upload request (shared hosting often has no queue worker).
    'queue_conversions' => false,

    // How long signed links to private files stay valid (minutes).
    'private_link_minutes' => 60,

    // Never accepted, whatever the settings say (checked on the extension and on the detected type).
    'blocked_extensions' => [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash',
        'exe', 'msi', 'com', 'bat', 'cmd', 'scr', 'dll', 'jar', 'vbs', 'ps1', 'js', 'mjs', 'html', 'htm', 'xhtml', 'shtml',
        'svg', 'svgz', 'xml', 'htaccess', 'htpasswd', 'asp', 'aspx', 'jsp', 'swf',
    ],

    // Detected MIME types that are never accepted.
    'blocked_mimes' => [
        'text/x-php', 'application/x-php', 'application/x-httpd-php', 'application/x-sh', 'text/x-shellscript',
        'application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'text/html', 'image/svg+xml',
        'application/javascript', 'text/javascript', 'application/java-archive',
    ],
];
