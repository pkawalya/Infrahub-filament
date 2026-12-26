<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AiMessage extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'ai_conversation_id', 'role', 'content', 'tokens'];
}
