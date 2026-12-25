<?php

return [
    'mail' => [
        'subject' => 'Your invitation to :app',
        'greeting' => 'Hello :name,',
        'intro' => ':inviter created an account for you on :app. Click the button below to set your password and sign in.',
        'intro_project' => ':inviter invited you to the project :project on :app. Click the button below to set your password and sign in.',
        'action' => 'Set password',
        'expires' => 'This link is valid for :hours hours and can be used only once.',
        'ignore' => 'If you were not expecting this invitation, you can ignore this email.',
    ],
    'added' => [
        'subject' => 'You have been added to the project :project',
        'intro' => ':inviter added you to the project :project on :app.',
        'action' => 'Open project',
    ],
    'accepted' => 'Password set. Welcome!',
];
