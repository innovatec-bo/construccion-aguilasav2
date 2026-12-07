<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use RichanFongdasen\EloquentBlameable\BlameableTrait;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class User extends Authenticatable implements HasMedia
{
    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;
    use HasRoles;
    use SoftDeletes;
    use BlameableTrait;
    use InteractsWithMedia;

    protected $table = "sec_users";
    protected $primaryKey = "id_usr";

    const CREATED_AT = 'createdon_usr';
    const UPDATED_AT = 'editedon_usr';
    const UPDATED_BY = 'editedby_usr';

    protected $guarded = [
        'createdon_usr',
        'editedon_usr',
        'created_at',
        'updated_at',
        'created_by',
        'updated_by',
        'deleted_by'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
        'firstname_usr',
        'lastname_usr',
        'email_usr',
        'facebookid_usr',
        'phone_usr',
        'password_usr',
        'avatar_usr',
        'passwordhash_usr',
        'activationhash_usr',
        'status_usr',
        'tax_deductible_usr',
        'googleid_usr',
        ''
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = [
        'profile_photo_url',
    ];

    public function getFullNameAttribute() 
    {
        return ucwords(strtolower($this->firstname_usr)) . ' ' . ucwords(strtolower($this->lastname_usr));
    }

    public function statusResponsible()
    {
        return $this->hasMany(StatusResponsible::class, 'user_id_sre');
    }

    public function getAuthPassword()
    {
        return $this->password_usr;
    }

    public function registerMediaCollections(): void
    {
        $this
            ->addMediaCollection('default')
            ->useFallbackUrl($this->getFallbackAvatarUrl())
            ->singleFile();
    }

    protected function getFallbackAvatarUrl(): string
    {
        // Separamos por espacios limpiando espacios múltiples o al inicio/final
        $firstNames = preg_split('/\s+/', trim((string) $this->firstname_usr), -1, PREG_SPLIT_NO_EMPTY);
        $lastNames  = preg_split('/\s+/', trim((string) $this->lastname_usr), -1, PREG_SPLIT_NO_EMPTY);

        $firstName = $firstNames[0] ?? '';
        $lastName  = $lastNames[0] ?? '';

        if ($firstName !== '' && $lastName !== '') {
            // Caso 1 y 2: Tiene nombre(s) y apellido(s) -> Primer nombre + Primer apellido (paterno)
            // Ej: "Gilberto Francisto" + "Molina Barrero" => "Gilberto Molina" (GM)
            // Ej: "jair" + "cussy" => "jair cussy" (JC)
            $avatarName = "{$firstName} {$lastName}";
        } elseif (count($firstNames) >= 2) {
            // Caso 3: 2 o más nombres y sin apellido -> Primer y segundo nombre
            // Ej: "Mario Alexis" + "" => "Mario Alexis" (MA)
            $avatarName = "{$firstNames[0]} {$firstNames[1]}";
        } elseif ($firstName !== '') {
            // Caso 4: 1 solo nombre y sin apellido -> ui-avatars toma las 2 primeras letras automáticamente
            // Ej: "Fiscal" => "FI"
            $avatarName = $firstName;
        } elseif ($lastName !== '') {
            // Caso extra de seguridad: Sin nombre, pero con apellido
            $avatarName = $lastName;
        } else {
            // Fallback total si ambos campos están vacíos
            $avatarName = 'US';
        }

        $query = http_build_query([
            'name'       => $avatarName,
            'size'       => 128,
            'background' => 'random', // O el color hex de tu tema sin '#', ej: '7367f0'
            'color'      => 'ffffff',
            'bold'       => 'true',
            'length'     => 2,
        ]);

        return "https://ui-avatars.com/api/?{$query}";
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('md')
              ->width(480)
              ->height(360)
              ->sharpen(10)->nonQueued();

        $this->addMediaConversion('sm')
              ->width(240)
              ->height(180)
              ->sharpen(10)->nonQueued();
    }
}
