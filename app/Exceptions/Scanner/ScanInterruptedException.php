<?php

namespace App\Exceptions\Scanner;

use RuntimeException;

/**
 * An operator paused, stopped or aborted the scan while a worker was running it.
 */
class ScanInterruptedException extends RuntimeException {}
