<?php

namespace App\Exceptions\Scanner;

use RuntimeException;

/**
 * A single request could not be completed (timeout, refused connection, TLS error).
 */
class RequestFailedException extends RuntimeException {}
