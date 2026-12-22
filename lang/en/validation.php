<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => 'The :attribute field must be accepted.',
    'accepted_if' => 'The :attribute field must be accepted when :other is :value.',
    'active_url' => 'The :attribute field must be a valid URL.',
    'after' => 'The :attribute field must be a date after :date.',
    'after_or_equal' => 'The :attribute field must be a date after or equal to :date.',
    'alpha' => 'The :attribute field must only contain letters.',
    'alpha_dash' => 'The :attribute field must only contain letters, numbers, dashes, and underscores.',
    'alpha_num' => 'The :attribute field must only contain letters and numbers.',
    'any_of' => 'The :attribute field is invalid.',
    'array' => 'The :attribute field must be an array.',
    'array_keys' => 'The :attribute field must only contain the following keys: :values.',
    'ascii' => 'The :attribute field must only contain single-byte alphanumeric characters and symbols.',
    'base64' => 'The :attribute field must be a valid Base64 string.',
    'before' => 'The :attribute field must be a date before :date.',
    'before_or_equal' => 'The :attribute field must be a date before or equal to :date.',
    'between' => [
        'array' => 'The :attribute field must have between :min and :max items.',
        'file' => 'The :attribute field must be between :min and :max kilobytes.',
        'numeric' => 'The :attribute field must be between :min and :max.',
        'string' => 'The :attribute field must be between :min and :max characters.',
    ],
    'boolean' => 'The :attribute field must be true or false.',
    'can' => 'The :attribute field contains an unauthorized value.',
    'confirmed' => 'The :attribute field confirmation does not match.',
    'contains' => 'The :attribute field is missing a required value.',
    'current_password' => 'The password is incorrect.',
    'date' => 'The :attribute field must be a valid date.',
    'date_equals' => 'The :attribute field must be a date equal to :date.',
    'date_format' => 'The :attribute field must match the format :format.',
    'decimal' => 'The :attribute field must have :decimal decimal places.',
    'declined' => 'The :attribute field must be declined.',
    'declined_if' => 'The :attribute field must be declined when :other is :value.',
    'different' => 'The :attribute field and :other must be different.',
    'digits' => 'The :attribute field must be :digits digits.',
    'digits_between' => 'The :attribute field must be between :min and :max digits.',
    'dimensions' => 'The :attribute field has invalid image dimensions.',
    'distinct' => 'The :attribute field has a duplicate value.',
    'doesnt_contain' => 'The :attribute field must not contain any of the following: :values.',
    'doesnt_end_with' => 'The :attribute field must not end with one of the following: :values.',
    'doesnt_start_with' => 'The :attribute field must not start with one of the following: :values.',
    'email' => 'The :attribute field must be a valid email address.',
    'encoding' => 'The :attribute field must be encoded in :encoding.',
    'ends_with' => 'The :attribute field must end with one of the following: :values.',
    'enum' => 'That :attribute is not in the list. Please choose again.',
    'exists' => 'That :attribute is not in the list. Please choose again.',
    'extensions' => 'The :attribute field must have one of the following extensions: :values.',
    'file' => 'The :attribute field must be a file.',
    'filled' => 'The :attribute field must have a value.',
    'gt' => [
        'array' => 'The :attribute field must have more than :value items.',
        'file' => 'The :attribute field must be greater than :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than :value.',
        'string' => 'The :attribute field must be greater than :value characters.',
    ],
    'gte' => [
        'array' => 'The :attribute field must have :value items or more.',
        'file' => 'The :attribute field must be greater than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than or equal to :value.',
        'string' => 'The :attribute field must be greater than or equal to :value characters.',
    ],
    'hex_color' => 'The :attribute field must be a valid hexadecimal color.',
    'image' => 'The :attribute field must be an image.',
    'in' => 'That :attribute is not in the list. Please choose again.',
    'in_array' => 'The :attribute field must exist in :other.',
    'in_array_keys' => 'The :attribute field must contain at least one of the following keys: :values.',
    'integer' => 'The :attribute field must be an integer.',
    'ip' => 'The :attribute field must be a valid IP address.',
    'ipv4' => 'The :attribute field must be a valid IPv4 address.',
    'ipv6' => 'The :attribute field must be a valid IPv6 address.',
    'json' => 'The :attribute field must be a valid JSON string.',
    'list' => 'The :attribute field must be a list.',
    'lowercase' => 'The :attribute field must be lowercase.',
    'lt' => [
        'array' => 'The :attribute field must have less than :value items.',
        'file' => 'The :attribute field must be less than :value kilobytes.',
        'numeric' => 'The :attribute field must be less than :value.',
        'string' => 'The :attribute field must be less than :value characters.',
    ],
    'lte' => [
        'array' => 'The :attribute field must not have more than :value items.',
        'file' => 'The :attribute field must be less than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be less than or equal to :value.',
        'string' => 'The :attribute field must be less than or equal to :value characters.',
    ],
    'mac_address' => 'The :attribute field must be a valid MAC address.',
    'max' => [
        'array' => 'The :attribute field must not have more than :max items.',
        'file' => 'The :attribute field must not be greater than :max kilobytes.',
        'numeric' => 'The :attribute field must not be greater than :max.',
        'string' => 'The :attribute field must not be greater than :max characters.',
    ],
    'max_digits' => 'The :attribute field must not have more than :max digits.',
    'mimes' => 'The :attribute field must be a file of type: :values.',
    'mimetypes' => 'The :attribute field must be a file of type: :values.',
    'min' => [
        'array' => 'The :attribute field must have at least :min items.',
        'file' => 'The :attribute field must be at least :min kilobytes.',
        'numeric' => 'The :attribute field must be at least :min.',
        'string' => 'The :attribute field must be at least :min characters.',
    ],
    'min_digits' => 'The :attribute field must have at least :min digits.',
    'missing' => 'The :attribute field must be missing.',
    'missing_if' => 'The :attribute field must be missing when :other is :value.',
    'missing_unless' => 'The :attribute field must be missing unless :other is :value.',
    'missing_with' => 'The :attribute field must be missing when :values is present.',
    'missing_with_all' => 'The :attribute field must be missing when :values are present.',
    'multiple_of' => 'The :attribute field must be a multiple of :value.',
    'not_in' => 'That :attribute is not in the list. Please choose again.',
    'not_regex' => 'The :attribute field format is invalid.',
    'numeric' => 'The :attribute field must be a number.',
    'password' => [
        'letters' => 'The :attribute field must contain at least one letter.',
        'mixed' => 'The :attribute field must contain at least one uppercase and one lowercase letter.',
        'numbers' => 'The :attribute field must contain at least one number.',
        'symbols' => 'The :attribute field must contain at least one symbol.',
        'uncompromised' => 'The given :attribute has appeared in a data leak. Please choose a different :attribute.',
    ],
    'present' => 'The :attribute field must be present.',
    'present_if' => 'The :attribute field must be present when :other is :value.',
    'present_unless' => 'The :attribute field must be present unless :other is :value.',
    'present_with' => 'The :attribute field must be present when :values is present.',
    'present_with_all' => 'The :attribute field must be present when :values are present.',
    'prohibited' => 'The :attribute field is prohibited.',
    'prohibited_if' => 'The :attribute field is prohibited when :other is :value.',
    'prohibited_if_accepted' => 'The :attribute field is prohibited when :other is accepted.',
    'prohibited_if_declined' => 'The :attribute field is prohibited when :other is declined.',
    'prohibited_unless' => 'The :attribute field is prohibited unless :other is in :values.',
    'prohibits' => 'The :attribute field prohibits :other from being present.',
    'regex' => 'The :attribute field format is invalid.',
    'required' => 'The :attribute field is required.',
    'required_array_keys' => 'The :attribute field must contain entries for: :values.',
    'required_if' => 'The :attribute field is required when :other is :value.',
    'required_if_accepted' => 'The :attribute field is required when :other is accepted.',
    'required_if_declined' => 'The :attribute field is required when :other is declined.',
    'required_unless' => 'The :attribute field is required unless :other is in :values.',
    'required_with' => 'The :attribute field is required when :values is present.',
    'required_with_all' => 'The :attribute field is required when :values are present.',
    'required_without' => 'The :attribute field is required when :values is not present.',
    'required_without_all' => 'The :attribute field is required when none of :values are present.',
    'same' => 'The :attribute field must match :other.',
    'size' => [
        'array' => 'The :attribute field must contain :size items.',
        'file' => 'The :attribute field must be :size kilobytes.',
        'numeric' => 'The :attribute field must be :size.',
        'string' => 'The :attribute field must be :size characters.',
    ],
    'starts_with' => 'The :attribute field must start with one of the following: :values.',
    'string' => 'The :attribute field must be a string.',
    'timezone' => 'The :attribute field must be a valid timezone.',
    'unique' => 'The :attribute has already been taken.',
    'uploaded' => 'The :attribute failed to upload.',
    'uppercase' => 'The :attribute field must be uppercase.',
    'url' => 'The :attribute field must be a valid URL.',
    'ulid' => 'The :attribute field must be a valid ULID.',
    'uuid' => 'The :attribute field must be a valid UUID.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'google.client_id' => [
            'regex' => 'A Client ID may only contain letters, digits and `.` `_` `-`, e.g. `123456-abc.apps.googleusercontent.com` or `Ov23liAbCd12`.',
        ],
        'github.client_id' => [
            'regex' => 'A Client ID may only contain letters, digits and `.` `_` `-`, e.g. `123456-abc.apps.googleusercontent.com` or `Ov23liAbCd12`.',
        ],
        'domains' => [
            'regex' => 'Domains may only contain letters, digits, `.` and `-`, separated by commas, e.g. `tpone.group, example.com`.',
        ],
        'webhook' => [
            'regex' => 'The webhook must be a Slack address starting with `https://hooks.slack.com/`, e.g. `https://hooks.slack.com/services/T000/B000/XXXX`.',
        ],
        'telegram_token' => [
            'regex' => 'A bot token looks like `<digits>:<text>`, e.g. `123456789:AAH…` (get it from @BotFather).',
        ],
        'branch' => [
            'regex' => 'A branch name may only contain letters, digits and `-` `_` `.` `/`, e.g. `main` or `release/1.0`.',
        ],
        'key' => [
            'regex' => 'The tour key may only use lowercase letters, numbers, dashes and `/`, e.g. `projects/test-cases`.',
        ],
        'db_database' => [
            'regex' => 'The database name may only use letters without accents, numbers and underscores, e.g. `cpaneluser_tm`.',
        ],
        'amb_id' => [
            'regex' => '`amb_id` must look like `AMB-<MODULE>-<number>`, e.g. `AMB-LOGIN-01`.',
        ],
        'avatar' => [
            'dimensions' => 'The avatar must be between 64 and 8,000 pixels wide and high.',
            'required' => 'Please choose an avatar image.',
        ],
        'body' => [
            'required_without' => 'Enter some text or attach a file.',
        ],
        'color' => [
            'regex' => 'The color must be a hex code (`#` and 6 characters, e.g. `#008AEE`) or one of the presets.',
        ],
        'files.*.path' => [
            'regex' => 'This file type cannot be imported. The Import page accepts `.md` and `.xlsx`; the API accepts only `.md`.',
        ],
        'folder' => [
            'regex' => 'The folder may contain only lowercase letters (a–z), digits, and `-`, with no spaces. E.g. `login`, `sales-order`.',
        ],
        'manager_ids' => [
            'required' => 'Please choose at least one Project Manager.',
        ],
        'module' => [
            'regex' => 'The module prefix must start with a letter (A–Z), followed only by letters and digits, with no spaces, in uppercase. E.g. `LOGIN`.',
        ],
        'modules.*.prefix' => [
            'regex' => 'The module prefix must start with a letter (A–Z), followed only by letters and digits, with no spaces, in uppercase. E.g. `LOGIN`.',
        ],
        'milestone' => [
            'regex' => 'A milestone code uses lowercase letters, digits, and `.` `_` `-`, for example `release_2.0`.',
        ],
        'slug' => [
            'regex' => 'A milestone code uses lowercase letters, digits, and `.` `_` `-`, for example `release_2.0`.',
        ],
        'namespace' => [
            'regex' => 'The folder name may contain only letters (a–z), digits, and `-`, with no spaces. E.g. `book-api`. Leave it empty if the documents are directly in `docs/`.',
        ],
        'phone' => [
            'regex' => 'The phone number must have 6 to 30 characters: digits, spaces, and `+` `-` `.` `(` `)` only. E.g. `+84 901 234 567`.',
        ],
        'prefix' => [
            'regex' => 'The prefix must start with a letter (A–Z), followed only by letters and digits, with no spaces. E.g. `LOGIN`, `CUST`.',
        ],
        'project_id' => [
            'required' => 'Please choose a project.',
        ],
        'req_id' => [
            'regex' => '`req_id` must look like `REQ-<MODULE>-<number>`, e.g. `REQ-LOGIN-01`.',
        ],
        'req_ids.*' => [
            'regex' => 'Each ID in `req_ids` must look like `REQ-<MODULE>-<number>`, e.g. `REQ-LOGIN-01`.',
        ],
        'risk_id' => [
            'regex' => '`risk_id` must look like `RISK-<MODULE>-<number>`, e.g. `RISK-LOGIN-01`.',
        ],
        'roles' => [
            'required' => 'Please choose at least one role.',
        ],
        'runner_id' => [
            'required' => 'Please choose a runner.',
        ],
        'sidebar' => [
            'regex' => 'The sidebar color must be a hex code: `#` and 6 characters, e.g. `#008AEE`.',
        ],
        'story' => [
            'regex' => '`story` must look like `STORY-<MODULE>-<number>`, e.g. `STORY-LOGIN-01`.',
        ],
        'tags.*' => [
            'regex' => 'Each tag must start with `@`, followed only by letters, digits, `_`, and `-`, with no spaces. E.g. `@Smoke`.',
        ],
        'tc_id' => [
            'regex' => '`tc_id` must look like `<SYSTEM>_<MODULE>_TC_<number>`, e.g. `CRM_LOGIN_TC_001`.',
        ],
        'test_cases' => [
            'required' => 'Please choose at least one test case.',
        ],
        'user_id' => [
            'required' => 'Please choose a user.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [
        'google.client_id' => 'Client ID',
        'github.client_id' => 'Client ID',
        'domains' => 'auto sign-up domains',
        'webhook' => 'Slack webhook',
        'telegram_token' => 'Telegram bot token',
        'repo' => 'GitHub repo',
        'admin_email' => 'Admin email',
        'admin_name' => 'Admin full name',
        'admin_password' => 'Admin password',
        'app_url' => 'site address',
        'db_database' => 'database name',
        'db_host' => 'database host',
        'db_password' => 'database password',
        'db_port' => 'database port',
        'db_username' => 'database user',
        'mail_from' => 'from address',
        'mail_host' => 'SMTP host',
        'mail_password' => 'email password',
        'mail_port' => 'SMTP port',
        'mail_username' => 'email account',
        'accent' => 'highlight color',
        'actual' => 'actual result',
        'agent' => 'AI agent',
        'assignee_id' => 'assignee',
        'avatar' => 'avatar',
        'bio' => 'bio',
        'body' => 'text',
        'branch' => 'branch',
        'build' => 'build',
        'changed_on' => 'change date',
        'ci_url' => 'CI link',
        'code' => 'authentication code',
        'color' => 'color',
        'commit' => 'commit',
        'copy_from' => 'source role',
        'criteria' => 'exit criteria',
        'current_password' => 'current password',
        'days' => 'expiry',
        'decision' => 'decision',
        'density' => 'density',
        'text_size' => 'text size',
        'department' => 'department',
        'deprecated_rows' => 'items moved to Deprecated',
        'description' => 'description',
        'device' => 'browser or device',
        'due_date' => 'due date',
        'due_on' => 'release date',
        'email' => 'email',
        'environment' => 'environment',
        'expected' => 'expected result',
        'failed_step' => 'failed step',
        'file' => 'file',
        'files' => 'files',
        'files.*' => 'file',
        'folder' => 'folder',
        'found_on' => 'found on date',
        'from' => 'start date',
        'job_title' => 'job title',
        'label' => 'role name',
        'labels' => 'labels',
        'labels.*' => 'label',
        'lang' => 'language',
        'lines' => 'extra items',
        'manager_ids' => 'Project Manager',
        'manager_ids.*' => 'Project Manager',
        'mentions' => 'mentions',
        'mentions.*' => 'mention',
        'milestone_id' => 'release milestone',
        'model' => 'model',
        'module' => 'module',
        'module_id' => 'module',
        'module_min_rows' => 'minimum test cases',
        'module_percent' => 'share of module test cases',
        'name' => 'name',
        'namespace' => 'folder in the skills repo',
        'note' => 'note',
        'objectives' => 'test objectives',
        'options' => 'options',
        'out_of_scope' => 'out of scope',
        'parent_id' => 'parent ticket',
        'password' => 'password',
        'password_confirmation' => 'password confirmation',
        'permission' => 'permission',
        'phone' => 'phone number',
        'platform' => 'platform',
        'prefix' => 'prefix',
        'primary' => 'main button color',
        'priority' => 'priority',
        'project_id' => 'project',
        'q' => 'search text',
        'recovery_code' => 'recovery code',
        'requirements' => 'changed requirements',
        'resolution' => 'resolution',
        'result' => 'result',
        'review_status' => 'review status',
        'roles' => 'roles',
        'roles.*' => 'role',
        'round' => 'round',
        'run_id' => 'CI run ID',
        'runner_id' => 'runner',
        'scope' => 'scope',
        'severity' => 'severity',
        'sidebar' => 'sidebar color',
        'slug' => 'milestone code',
        'starts_on' => 'testing start date',
        'status' => 'status',
        'step_results' => 'step results',
        'step_results.*' => 'step result',
        'steps' => 'steps',
        'story_id' => 'user story',
        'target' => 'linked ticket',
        'test_case' => 'test case',
        'test_case_id' => 'test case',
        'test_cases' => 'test cases',
        'test_cases.*' => 'test case',
        'test_result_id' => 'test result',
        'theme' => 'theme',
        'ticket' => 'source ticket',
        'timeout_minutes' => 'time limit',
        'title' => 'title',
        'to' => 'end date',
        'type' => 'type',
        'updated_rows' => 'existing items edited',
        'user_id' => 'user',
        'version' => 'version',
        'workflow' => 'workflow',
        'write' => 'write access',
    ],

];
