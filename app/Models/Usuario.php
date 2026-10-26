<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
//Agregue modelo de Notificable para la notificacion y el correo
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;


class Usuario extends Authenticatable
{
    use HasApiTokens, Notifiable, HasPushSubscriptions;
protected $table = 'usuarios';
    protected $fillable = [
        'id_fraccionamiento',
        'id_rol',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'telefono',
        'email',
        'password',
        'activo',
        'foto_perfil',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::updated(function (self $usuario) {
            if ($usuario->wasChanged('activo') && !$usuario->activo) $usuario->tokens()->delete();
        });
        static::deleting(fn (self $usuario) => $usuario->asegurarEliminable());
    }

    public function asegurarEliminable(): void
    {
        abort_if(Cargo::where('id_usuario', $this->id)->exists()
            || Pago::where('id_usuario', $this->id)->exists()
            || $this->reportes()->whereNotNull('comision_aceptada_at')->exists(), 409,
            'Esta cuenta tiene historial financiero y no se puede eliminar. Desactívala para conservar sus pagos y comisiones.');
    }

    protected function casts(): array
    {
        return [
            'password'          => 'hashed',
            'activo'            => 'boolean',
            'email_verified_at' => 'datetime',
        ];
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'id_rol');
    }

    public function lotes()
    {
        return $this->belongsToMany(
            Lote::class,
            'lotes_usuarios',
            'id_usuario',
            'id_lote'
        )->withPivot('id_tipo_residente', 'activo')
        ->withTimestamps();
    }

    public function bitacoras()
    {
        return $this->hasMany(Bitacora::class, 'id_usuario');
    }

    public function reportes()
    {
        return $this->hasMany(Reporte::class, 'id_usuario');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'id_usuario');
    }
}
