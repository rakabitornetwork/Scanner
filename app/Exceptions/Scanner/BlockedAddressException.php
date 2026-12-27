<?php

namespace App\Exceptions\Scanner;

use RuntimeException;

/**
 * The URL is malformed, unresolvable, or points to an address scans may not reach.
 */
class BlockedAddressException extends RuntimeException {}
