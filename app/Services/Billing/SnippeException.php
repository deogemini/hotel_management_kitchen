<?php

namespace App\Services\Billing;

use RuntimeException;

/** Snippe refused a request or couldn't be reached. The message is for logs, not for hotels. */
class SnippeException extends RuntimeException {}
