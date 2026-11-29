<?php
// Supply aún no está migrado al Router: el resto de sus métodos sigue
// resolviéndose por el fallback legacy (/supply/<metodo>). Aquí solo van las
// rutas nuevas. El permiso (33, Reportes de Abastos) se valida en el
// controlador con authorized(), igual que en el resto de la migración.
return [
    group('supply/', [
        route('incrementos/', [Supply::class, 'incrementos'], name: 'supply.incrementos', methods: ['GET']),
        route('incrementos/datos/', [Supply::class, 'incrementos_datos'], name: 'supply.incrementos_datos', methods: ['GET']),
        route('incrementos/<int:codgas>/<int:folio>/facturas/<int:nro>/', [Supply::class, 'incrementos_factura'], name: 'supply.incrementos_factura', methods: ['GET']),
    ]),
];
