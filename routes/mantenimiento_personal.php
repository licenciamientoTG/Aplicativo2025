<?php
return [group('mantenimiento-personal/', [
 route('', [mantenimiento_personal::class, 'index'], name: 'mantenimiento_personal.index', methods: ['GET'], alias: ['mantenimiento_personal/index']),
 route('guardar/', [mantenimiento_personal::class, 'guardar'], name: 'mantenimiento_personal.guardar', methods: ['POST'], alias: ['mantenimiento_personal/guardar']),
])];
