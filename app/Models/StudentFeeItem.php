<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentFeeItem extends Model
{
    protected $fillable = ['student_fee_id', 'name', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];
}
