<?php

return [
    'server' => [
        'title' => 'Sorry, something went wrong on our side',
        'text' => 'Our team has been notified automatically. If this blocks you, send us the code below so we can look into it right away.',
        'toast' => 'Sorry, something went wrong on our side. Our team has been notified — send us the code below if the problem continues.',
    ],
    'code' => 'Error code',
    'copy' => 'Copy code',
    'copied' => 'Copied',
    'whatsapp' => 'Send to our team on WhatsApp',
    'details' => 'View details',
    'retry' => 'Try again',
    'home' => [
        'dashboard' => 'Back to dashboard',
        'site' => 'Back to home',
    ],
    'whatsapp_message' => 'Hi :site team, I ran into a problem. Error code: :code (page: :url)',

    'status' => [
        403 => ['title' => 'Access denied', 'text' => 'You do not have access to this page or action.'],
        404 => ['title' => 'Page not found', 'text' => 'The page or data you are looking for does not exist or has been removed. Reload the previous page to see the latest data.'],
        413 => ['title' => 'File too large', 'text' => 'The file you sent is over the limit. Go back and choose a smaller file (max 10 MB per file).'],
        419 => ['title' => 'Session expired', 'text' => 'This page has been open for too long. Reload the page and try again.'],
        429 => ['title' => 'Too many requests', 'text' => 'You did too many actions in a short time. Wait about a minute and try again.'],
        'default' => ['title' => 'Request could not be processed', 'text' => 'Reload the page and try again.'],
    ],
    'link_expired' => [
        'activation' => 'This activation link has expired (valid for 7 days). Enter your email below and we will send you a new link to set your password.',
        'download' => 'This download link has expired. Open the project page again and click download once more.',
        'generic' => 'This link has expired or is invalid. Please open it again from the previous page.',
    ],
];
