<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The risk service could not score right now: it is down, slow, refused the shared secret, or
 * answered with something that isn't a score. Worth trying again later (PB-25).
 */
class RiskServiceUnavailable extends RuntimeException {}
