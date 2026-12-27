<?php

namespace App\Exceptions\Scanner;

use RuntimeException;

/**
 * Too many consecutive failures: the target is considered down.
 */
class CircuitOpenException extends RuntimeException {}
