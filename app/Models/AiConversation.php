<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person's conversation with the assistant; nobody else sees it. */
class AiConversation extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'cde_project_id', 'title'];

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('id');
    }
}
