<?php
// Sin permission: en el Router, igual que el resto de la migracion: el control
// sigue siendo authorized(32) dentro del controlador. Sin alias: modulo nuevo,
// no hay URLs viejas que conservar.
return [
    group('monitor/', [
        route('', [Monitor::class, 'index'], name: 'monitor.index', methods: ['GET']),
        route('estaciones/', [Monitor::class, 'estaciones'], name: 'monitor.estaciones', methods: ['GET']),
        route('inventario/<int:codgas>/', [Monitor::class, 'inventario'], name: 'monitor.inventario', methods: ['GET']),
    ]),
];
