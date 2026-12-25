<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Business extends Model
{
    protected $table = 'businesses';

    protected $guarded = ['id'];
}
