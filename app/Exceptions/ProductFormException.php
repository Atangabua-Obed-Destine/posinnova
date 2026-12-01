<?php

namespace App\Exceptions;

/**
 * PosInnova: a product could not be saved for a reason the user can act on (no unit, no variation, a variation
 * that still has stock...). Its message is written for the user; the product form shows it and keeps what was
 * typed. Any other exception stays "Something went wrong" (details only in the log).
 */
class ProductFormException extends \Exception
{
}
