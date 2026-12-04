<?php

namespace App\Models;

use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;
use Modules\Appointments\Models\AppointmentProfessional;
use Modules\Appointments\Models\AvailabilitySlot;
use Modules\Appointments\Models\ProfessionalProfile;
use Modules\Appointments\Models\UrgentAlert;
use Modules\Auth\Enums\UserRole;
use Modules\Library\Models\Favorite;
use Modules\Subscriptions\Models\PartnerInstitution;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, MustVerifyEmailContract
{
    use HasApiTokens, HasFactory, MustVerifyEmail, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'education_level',
        'study_field',
        'faculty',
        'university',
        'university_id',
        'faculty_id',
        'onboarding_completed_at',
        'pseudonym',
        'preferred_language',
        'notifications_enabled',
        'email_notifications',
        'push_notifications',
        'fcm_token',
        'partner_institution_id',
        'partner_position',
        'ambassador_training_date',
        'is_ambassador_verified',
        'is_available_for_chat',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'app_authentication_recovery_codes',
    ];

    protected $attributes = [
        'role' => 'student',
        'is_active' => true,
        'preferred_language' => 'fr',
        'notifications_enabled' => true,
        'email_notifications' => true,
        'push_notifications' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_enabled_at' => 'datetime',
            'login_code_expires_at' => 'datetime',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'onboarding_completed_at' => 'datetime',
            'notifications_enabled' => 'boolean',
            'email_notifications' => 'boolean',
            'push_notifications' => 'boolean',
            'is_ambassador_verified' => 'boolean',
            'is_available_for_chat' => 'boolean',
            'ambassador_training_date' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if (
                $user->isDirty('role')
                && $user->getRawOriginal('role') === UserRole::Student->value
                && $user->role === UserRole::Professional
            ) {
                throw ValidationException::withMessages([
                    'role' => ['Un compte étudiant ne peut pas être converti en compte professionnel.'],
                ]);
            }
        });
    }

    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function hasCurrentConsent(string $consentType): bool
    {
        $latestConsent = $this->consents()
            ->where('consent_type', $consentType)
            ->latest('id')
            ->first();

        return $latestConsent?->granted === true
            && $latestConsent->version === config("privacy.consents.{$consentType}.version");
    }

    public function consentStatus(string $consentType): array
    {
        $latestConsent = $this->consents()
            ->where('consent_type', $consentType)
            ->latest('id')
            ->first();

        return [
            'granted' => $latestConsent?->granted === true
                && $latestConsent->version === config("privacy.consents.{$consentType}.version"),
            'version' => $latestConsent?->version,
            'recorded_at' => $latestConsent?->created_at,
            'current_version' => config("privacy.consents.{$consentType}.version"),
        ];
    }

    public function partnerUniversity(): BelongsTo
    {
        return $this->belongsTo(University::class, 'university_id');
    }

    public function partnerFaculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'faculty_id');
    }

    public function partnerInstitution(): BelongsTo
    {
        return $this->belongsTo(PartnerInstitution::class, 'partner_institution_id');
    }

    public function professionalProfile(): HasOne
    {
        return $this->hasOne(AppointmentProfessional::class, 'user_id');
    }

    public function professionalCareProfile(): HasOne
    {
        return $this->hasOne(ProfessionalProfile::class, 'user_id');
    }

    public function availabilitySlots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class, 'professional_id');
    }

    public function urgentAlerts(): HasMany
    {
        return $this->hasMany(UrgentAlert::class, 'student_id');
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->two_factor_secret;
    }

    public function saveAppAuthenticationSecret(?string $secret): void
    {
        DB::transaction(function () use ($secret): void {
            $this->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_enabled_at' => $secret ? now() : null,
                'two_factor_last_used_counter' => $secret ? intdiv(time(), 30) : null,
                'app_authentication_recovery_codes' => null,
            ])->save();

            if ($secret === null) {
                $this->tokens()->delete();
            }
        });
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(?array $codes): void
    {
        $this->forceFill(['app_authentication_recovery_codes' => $codes])->save();
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->role === UserRole::Admin;
    }
}
