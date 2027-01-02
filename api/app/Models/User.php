<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, MustVerifyEmail, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'bgg_username',
        'avatar_url',
        'discoverable',
        'share_activity',
        'interaction_feedback_enabled',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'locale',
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'discoverable' => 'boolean',
            'share_activity' => 'boolean',
            'interaction_feedback_enabled' => 'boolean',
        ];
    }

    /**
     * El idioma en que está usando la app, para escribirle en él cuando el correo lo provoca otra
     * persona (una solicitud de amistad llegaba en el idioma de quien la enviaba). Sin tocar
     * updated_at: no cambia nada de lo que ve la app.
     */
    public function rememberLocale(string $locale): void
    {
        if ($this->locale !== $locale) {
            static::withoutTimestamps(fn () => $this->forceFill(['locale' => $locale])->saveQuietly());
        }
    }

    /**
     * @return HasMany<UserGame, $this>
     */
    public function games(): HasMany
    {
        return $this->hasMany(UserGame::class);
    }

    /**
     * @return HasOne<ShareLink, $this>
     */
    public function shareLink(): HasOne
    {
        return $this->hasOne(ShareLink::class);
    }

    /**
     * @return HasMany<Play, $this>
     */
    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }

    /**
     * @return HasMany<BggImport, $this>
     */
    public function bggImports(): HasMany
    {
        return $this->hasMany(BggImport::class);
    }

    /**
     * Send our own branded, translated reset email instead of Laravel's
     * generic default (see App\Notifications\ResetPasswordNotification).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Same reasoning as sendPasswordResetNotification() above - Laravel's
     * own VerifyEmail notification is generic/unbranded, English-only.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }
}
