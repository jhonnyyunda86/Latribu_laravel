<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pedido extends Model
{
    protected $fillable = [
        'user_id',
        'mesa_id',
        'mesero_id',
        'total',
        'estado',
        'tipo_pedido',
        'observaciones'
    ];

    protected $casts = [
        'total' => 'decimal:2',
    ];

    protected $appends = [
        'tracking',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id');
    }

    public function mesero(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mesero_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'pedido_id');
    }

    public function factura(): HasOne
    {
        return $this->hasOne(Factura::class, 'pedido_id');
    }

    /**
     * Pedidos "reales": excluye los pedidos de $0 que se generan automáticamente
     * al crear una reserva (su comprobante se numera FAC-RES-*). Esos pedidos solo
     * existen para emitir el comprobante de la reserva en Facturas.
     */
    public function scopeSinReservas($query)
    {
        return $query->whereDoesntHave('factura', function ($q) {
            $q->where('numero_factura', 'like', 'FAC-RES-%');
        });
    }

    /** Solo los pedidos generados por reservas (comprobante FAC-RES-*). */
    public function scopeSoloReservas($query)
    {
        return $query->whereHas('factura', function ($q) {
            $q->where('numero_factura', 'like', 'FAC-RES-%');
        });
    }

    // Mutator para el estado
    public function setEstadoAttribute($value)
    {
        $map = [
            'En Espera' => 'pendiente',
            'En Preparación' => 'en_preparacion',
            'En Preparacion' => 'en_preparacion',
            'Entregado' => 'entregado',
            'Cancelado' => 'cancelado',
            'pendiente' => 'pendiente',
            'en_preparacion' => 'en_preparacion',
            'entregado' => 'entregado',
            'cancelado' => 'cancelado',
        ];
        $this->attributes['estado'] = $map[$value] ?? 'pendiente';
    }

    // Accessor para el estado
    public function getEstadoAttribute($value)
    {
        $map = [
            'pendiente' => 'En Espera',
            'en_preparacion' => 'En Preparación',
            'entregado' => 'Entregado',
            'pagado' => 'Entregado',
            'cancelado' => 'Cancelado',
        ];
        return $map[$value] ?? $value;
    }

    // Mutator para tipo_pedido
    public function setTipoPedidoAttribute($value)
    {
        $this->attributes['tipo_pedido'] = strtolower($value);
    }

    // Accessor para tipo_pedido
    public function getTipoPedidoAttribute($value)
    {
        return ucfirst($value);
    }

    /**
     * Información estructurada de seguimiento del estado en tiempo real.
     */
    public function getTrackingAttribute(): array
    {
        $estadoActual = $this->estado; // 'En Espera', 'En Preparación', 'Entregado', etc.
        $tipo = strtolower($this->attributes['tipo_pedido'] ?? 'mesa');
        $esDomicilio = $tipo === 'domicilio';
        $esRecoger = in_array($tipo, ['llevar', 'recoger']);

        $minutosCreacion = $this->created_at ? (int) $this->created_at->diffInMinutes(now()) : 0;
        $minutosActualizacion = $this->updated_at ? (int) $this->updated_at->diffInMinutes(now()) : 0;

        $pasoActual = 1;
        $porcentaje = 25;
        $titulo = 'Orden Recibida';
        $descripcion = 'Tu pedido ha sido recibido en el sistema y está a la espera de entrar a cocina.';

        if ($estadoActual === 'En Espera' || $estadoActual === 'pendiente') {
            $pasoActual = 1;
            $porcentaje = 25;
            $titulo = 'Orden Recibida';
            $descripcion = 'Hemos recibido tu orden correctamente con código #' . sprintf('ORD-%05d', $this->id) . '. En unos minutos entrará al área de cocina.';
        } elseif ($estadoActual === 'En Preparación' || $estadoActual === 'en_preparacion') {
            if ($minutosActualizacion >= 12 && ($esDomicilio || $esRecoger)) {
                $pasoActual = 3;
                $porcentaje = 75;
                $titulo = $esDomicilio ? 'En Camino / En Reparto' : 'Listo para Retiro en Gastrobar';
                $descripcion = $esDomicilio
                    ? 'Tu pedido ya salió de cocina y se encuentra en ruta con nuestro repartidor hacia tu dirección.'
                    : 'Tu pedido está recién empacado y listo para que lo retires en el mostrador del gastrobar.';
            } else {
                $pasoActual = 2;
                $porcentaje = 50;
                $titulo = 'En Cocina / En Preparación';
                $descripcion = 'Nuestros chefs y parrilleros están preparando tus platillos con ingredientes frescos.';
            }
        } elseif ($estadoActual === 'Entregado' || $estadoActual === 'entregado' || $estadoActual === 'pagado') {
            $pasoActual = 4;
            $porcentaje = 100;
            $titulo = '¡Pedido Entregado!';
            $descripcion = 'Tu pedido ha sido entregado exitosamente. ¡Buen provecho y gracias por elegir La Tribu!';
        } elseif ($estadoActual === 'Cancelado' || $estadoActual === 'cancelado') {
            $pasoActual = 0;
            $porcentaje = 0;
            $titulo = 'Pedido Cancelado';
            $descripcion = 'Este pedido ha sido cancelado por el restaurante o a solicitud del cliente.';
        }

        $nombrePaso3 = $esDomicilio ? 'En Camino' : ($esRecoger ? 'Listo para Retiro' : 'Listo para Servir');

        return [
            'paso_actual' => $pasoActual,
            'porcentaje' => $porcentaje,
            'titulo' => $titulo,
            'descripcion' => $descripcion,
            'tiempo_transcurrido' => $minutosCreacion . ' min',
            'tiempo_estimado' => '25-35 min',
            'codigo_orden' => sprintf('ORD-%05d', $this->id),
            'pasos' => [
                [
                    'numero' => 1,
                    'nombre' => 'Recibido',
                    'subtitulo' => 'Registrado',
                    'completado' => $pasoActual >= 1,
                    'activo' => $pasoActual === 1,
                ],
                [
                    'numero' => 2,
                    'nombre' => 'En Cocina',
                    'subtitulo' => 'Preparación',
                    'completado' => $pasoActual >= 2,
                    'activo' => $pasoActual === 2,
                ],
                [
                    'numero' => 3,
                    'nombre' => $nombrePaso3,
                    'subtitulo' => $esDomicilio ? 'Con repartidor' : ($esRecoger ? 'En mostrador' : 'En mesa'),
                    'completado' => $pasoActual >= 3,
                    'activo' => $pasoActual === 3,
                ],
                [
                    'numero' => 4,
                    'nombre' => 'Entregado',
                    'subtitulo' => 'Completado',
                    'completado' => $pasoActual >= 4,
                    'activo' => $pasoActual === 4,
                ],
            ],
        ];
    }
}
