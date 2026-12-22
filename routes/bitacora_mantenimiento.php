<?php
return [
    group('bitacora-mantenimiento/', [
        route('', [bitacora_mantenimiento::class, 'index'], name: 'bitacora_mantenimiento.index', methods: ['GET'], alias: ['bitacora_mantenimiento/index']),
        route('anual/', [bitacora_mantenimiento::class, 'anual'], name: 'bitacora_mantenimiento.anual', methods: ['GET'], alias: ['bitacora_mantenimiento/anual']),
        route('programacion/', [bitacora_mantenimiento::class, 'programacion'], name: 'bitacora_mantenimiento.programacion', methods: ['GET'], alias: ['bitacora_mantenimiento/programacion']),
        route('listar/', [bitacora_mantenimiento::class, 'listar'], name: 'bitacora_mantenimiento.listar', methods: ['GET'], alias: ['bitacora_mantenimiento/listar']),
        route('folios/', [bitacora_mantenimiento::class, 'folios'], name: 'bitacora_mantenimiento.folios', methods: ['POST']),
        route('responsables/', [bitacora_mantenimiento::class, 'responsables'], name: 'bitacora_mantenimiento.responsables', methods: ['GET'], alias: ['bitacora_mantenimiento/responsables']),
        route('programar/', [bitacora_mantenimiento::class, 'programar'], name: 'bitacora_mantenimiento.programar', methods: ['POST'], alias: ['bitacora_mantenimiento/programar']),
        route('activar/', [bitacora_mantenimiento::class, 'activar'], name: 'bitacora_mantenimiento.activar', methods: ['POST'], alias: ['bitacora_mantenimiento/activar']),
        route('firmar/', [bitacora_mantenimiento::class, 'firmar'], name: 'bitacora_mantenimiento.firmar', methods: ['POST'], alias: ['bitacora_mantenimiento/firmar']),
        route('manual/', [bitacora_mantenimiento::class, 'manual'], name: 'bitacora_mantenimiento.manual', methods: ['POST'], alias: ['bitacora_mantenimiento/manual']),
    ]),
];
