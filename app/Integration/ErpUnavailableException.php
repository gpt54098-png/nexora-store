<?php

namespace App\Integration;

use RuntimeException;

/** The ERP could not be reached or did not answer. Retryable. */
class ErpUnavailableException extends RuntimeException {}
