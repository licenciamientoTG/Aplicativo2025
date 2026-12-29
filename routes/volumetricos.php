<?php
// Volumétricos SAT (reporte mensual).
// El permiso sigue en el authorized() del controlador, como el resto (D9).
return [
    group('volumetricos/', [
        route('', [Volumetricos::class, 'index'], name: 'volumetricos.index', methods: ['GET']),
        route('guardar/', [Volumetricos::class, 'guardar'], name: 'volumetricos.guardar', methods: ['POST']),
        route('reportes/', [Volumetricos::class, 'reportes'], name: 'volumetricos.reportes', methods: ['GET']),
        route('<int:id>/compras/', [Volumetricos::class, 'compras'], name: 'volumetricos.compras', methods: ['GET']),
        route('<int:id>/xml/', [Volumetricos::class, 'descargar'], name: 'volumetricos.descargar', methods: ['GET']),
    ]),
];
