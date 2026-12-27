<?php

namespace App\Models;

// Keep the original UAT records and their consent separate from the combined instrument.
class UsabilityResponse extends UatResponse
{
    protected $table = 'usability_responses';
}
