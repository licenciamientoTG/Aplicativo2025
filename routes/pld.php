<?php
// Cumplimiento LFPIORPI (expedientes PLD de clientes débito). Módulo nuevo: sin alias.
// Permiso 118 ("Cumplimiento LFPIORPI - Ver", docs/sql/pld_cumplimiento_permisos.sql); si el id
// generado fuera otro, cambiar también Pld::PERMISO. El RFC del expediente va por query string
// (?rfc=): un RFC puede llevar & o Ñ y IIS lo rompería dentro de la URL reescrita. El orden importa:
// las rutas fijas (subir/, baja/, historial/) van antes que la de comodín <id>.
return [
    group('pld/', [
        route('', [Pld::class, 'index'], name: 'pld.index', methods: ['GET'], permission: 118),
        route('mes/<str:mes>/', [Pld::class, 'mes'], name: 'pld.mes', methods: ['GET'], permission: 118),
        route('anual/<int:anio>/', [Pld::class, 'anual'], name: 'pld.anual', methods: ['GET'], permission: 118),
        route('matriz-expedientes/<int:anio>/', [Pld::class, 'matriz_expedientes'], name: 'pld.matriz_expedientes', methods: ['GET'], permission: 118),
        route('detalle/<str:mes>/', [Pld::class, 'detalle'], name: 'pld.detalle', methods: ['GET'], permission: 118),
        route('control-aviso/', [Pld::class, 'control_guardar'], name: 'pld.control_guardar', methods: ['POST'], permission: 118),
        route('liquidacion/', [Pld::class, 'liquidacion_guardar'], name: 'pld.liquidacion_guardar', methods: ['POST'], permission: 118),
        route('expedientes/', [Pld::class, 'todos'], name: 'pld.todos', methods: ['GET'], permission: 118),
        route('guardar-expediente/', [Pld::class, 'expediente_guardar'], name: 'pld.expediente_guardar', methods: ['POST'], permission: 118),
        route('expediente/', [Pld::class, 'expediente'], name: 'pld.expediente', methods: ['GET'], permission: 118),
        route('documento/subir/', [Pld::class, 'documento_subir'], name: 'pld.documento_subir', methods: ['POST'], permission: 118),
        route('documento/baja/', [Pld::class, 'documento_baja'], name: 'pld.documento_baja', methods: ['POST'], permission: 118),
        route('documento/historial/<int:expediente_id>/<str:tipo>/', [Pld::class, 'documento_historial'], name: 'pld.documento_historial', methods: ['GET'], permission: 118),
        route('documento/<int:id>/', [Pld::class, 'documento_descargar'], name: 'pld.documento_descargar', methods: ['GET'], permission: 118),
    ]),
];
