<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;

class Admin extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    use HasFactory, Notifiable, SoftDeletes;
    use InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'status',
        'receive_alerts',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'receive_alerts' => 'boolean',
        ];
    }

    public function assignedEnquiries() { return $this->hasMany(Enquiry::class, 'assigned_agent_id'); }

    /**
     * Who gets system alert emails (TripJack low balance, rate limit):
     * active Super Admins who haven't switched "Receive alert emails" off.
     */
    public function scopeAlertRecipients($query)
    {
        return $query->where('status', 'Active')->where('role', 'Super Admin')->where('receive_alerts', true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === 'Active';
    }
}
