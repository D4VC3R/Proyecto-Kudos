<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Id de una persona en una fuente externa. (provider, external_id) es único, y cada persona tiene uno por fuente. */
class PersonSource extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    protected $fillable = ['person_id', 'provider', 'external_id'];
}
