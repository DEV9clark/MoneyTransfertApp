<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    use HasFactory;

    /** Champs exposés aux applications (liste publique des pays). */
    public const PUBLIC_FIELDS = ['id', 'name', 'code', 'currency', 'phone_code', 'is_active'];

    protected $fillable = [
        'name',
        'code',
        'currency',
        'phone_code',
        'is_active',
        'contact_phone',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function transferModes()
    {
        return $this->hasMany(TransferMode::class);
    }

    public function clients()
    {
        return $this->hasMany(Client::class);
    }

    /** Le pays est-il utilisé (agents, clients, transactions) ? Dans ce cas on le désactive au lieu de le supprimer. */
    public function isUsed(): bool
    {
        return $this->users()->exists()
            || $this->clients()->exists()
            || Transaction::where('destination_country_id', $this->id)->exists();
    }
}
