<?php

namespace App\Recruitment\Exceptions;

use RuntimeException;

/**
 * The GRH could not take the pre-registration (not configured, unreachable,
 * refused). The message is shown in the admin; sending again is possible.
 */
class GrhUnavailable extends RuntimeException {}
