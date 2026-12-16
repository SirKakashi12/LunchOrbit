<?php

// AJAX endpoint for job seeker messaging (the real work is in private/messages_handler.php).

require_once '../private/session.php';
require_once '../private/messages_handler.php';

handle_messages_request("job_seeker");
