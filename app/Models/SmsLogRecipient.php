<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsLogRecipient extends Model
{
    protected $guarded = [];

    public function smsLog()
    {
        return $this->belongsTo(SmsLog::class);
    }
}