<?php
declare(strict_types=1);

require_once __DIR__ . '/../web/app/espera.php';

$dia = array_replace($base, ['fecha' => '2027-01-11']);
$grande = crear_cita($db, array_replace($dia, ['tamano' => 'grande']), [], false, $ahora);
igual([], disponibilidad($db, $chi, '2027-01', $ahora)[$dia['fecha']] ?? []);
falla('ocupado', fn () => crear_cita($db, array_replace($dia, ['hora' => '14:00']), [], false, $ahora));
falla('ocupado', fn () => crear_cita($db, array_replace($dia, ['hora' => '13:00']), [], true, $ahora));
cambiar_estado($db, $grande['id'], 'cancelada');

$manualCercana = crear_cita($db, array_replace($dia, ['hora' => '13:30', 'nombre' => 'Lucía']), [], true, $ahora);
igual(['11:00'], disponibilidad($db, $chi, '2027-01', $ahora)[$dia['fecha']]);
igual([], disponibilidad($db, $chi, '2027-01', $ahora, duracion: 180)[$dia['fecha']] ?? []);
falla('ocupado', fn () => crear_cita($db, array_replace($dia, ['tamano' => 'mediano']), [], false, $ahora));
igual(['fotos' => 'requerido'], falla('validacion',
    fn () => crear_cita($db, array_replace($dia, ['tipo' => 'coverup']), [], false, $ahora))->campos);
igual(['tipo' => 'invalido', 'tamano' => 'invalido'], falla('validacion',
    fn () => crear_cita($db, array_replace($dia, ['tipo' => 'otro', 'tamano' => 'extra']), [], false, $ahora))->campos);

$solicitud = crear_cita($db, $dia, [], false, $ahora);
$error = falla('ocupado', fn () => aceptar_cita($db, $solicitud['id'], 180));
igual('Lucía', $error->conflicto['nombre']);
igual('13:30', $error->conflicto['hora']);
igual('pendiente', obtener_cita($db, $solicitud['id'])['estado']);
aceptar_cita($db, $solicitud['id'], 120);
falla('estado_cambiado', fn () => cambiar_estado($db, $solicitud['id'], 'cancelada', estadosOrigen: ['pendiente']));
igual('confirmada', obtener_cita($db, $solicitud['id'])['estado']);
cambiar_estado($db, $solicitud['id'], 'cancelada');
falla('ocupado', fn () => cambiar_estado($db, $grande['id'], 'confirmada'));

$reagendable = crear_cita($db, array_replace($base, ['fecha' => '2027-01-06']), [], false, $ahora);
aceptar_cita($db, $reagendable['id'], 240);
falla('ocupado', fn () => reagendar_cita($db, $reagendable['id'], $chi, $dia['fecha'], '11:00', $ahora));
cambiar_estado($db, $manualCercana['id'], 'cancelada');
reagendar_cita($db, $reagendable['id'], $chi, $dia['fecha'], '11:00', $ahora);
$movida = obtener_cita($db, $reagendable['id']);
igual($dia['fecha'], $movida['fecha']);
igual(240, (int) $movida['duracion']);
igual([], disponibilidad($db, $chi, '2027-01', $ahora)[$dia['fecha']] ?? []);

$mesSiguiente = array_replace($periodo, ['fecha_inicio' => '2027-01-31', 'fecha_fin' => '2027-02-04',
    'dias_semana' => ['1', '2', '3', '4', '7'], 'horarios' => ['01:00', '03:00', '11:00', '14:00']]);
guardar_estancia($db, $mesSiguiente);
crear_cita($db, array_replace($base, ['fecha' => '2027-01-31', 'hora' => '21:00', 'tamano' => 'grande']), [], true, $ahora);
igual(['03:00', '11:00', '14:00'], disponibilidad($db, $chi, '2027-02', $ahora)['2027-02-01']);
falla('ocupado', fn () => crear_cita($db, array_replace($base, ['fecha' => '2027-02-01', 'hora' => '01:00']), [], false, $ahora));
$reservaConcurrente = array_replace($base, ['fecha' => '2027-02-02', 'hora' => '11:00', 'tamano' => 'grande']);
probar_concurrencia($config, $db, $reservaConcurrente, $ahora,
    array_replace($reservaConcurrente, ['hora' => '14:00', 'tamano' => 'chico']));

$sedeDenver = ['nombre' => 'Chihuahua', 'ciudad' => 'Chihuahua', 'pais' => 'México',
    'zona_horaria' => 'America/Denver', 'activa' => '1'];
guardar_estancia($db, array_replace($mesSiguiente, ['sede_id' => $ny, 'fecha_inicio' => '2027-02-05',
    'fecha_fin' => '2027-02-05', 'dias_semana' => ['5']]));
crear_cita($db, array_replace($base, ['fecha' => '2027-02-04', 'hora' => '22:00']), [], true, $ahora);
crear_cita($db, array_replace($base, ['sede_id' => $ny, 'fecha' => '2027-02-05', 'hora' => '01:30']), [], true, $ahora);
falla('zona_citas', fn () => guardar_sede($db, $sedeDenver, $chi));
igual('America/Chihuahua', consulta($db, 'SELECT zona_horaria FROM sedes WHERE id = ?', [$chi])->fetchColumn());

$contacto = ['sede_id' => $chi, 'nombre' => 'Lina', 'telefono' => '+52 614 555 5555', 'idioma' => 'fr'];
registrar_espera($db, $contacto);
registrar_espera($db, array_replace($contacto, ['telefono' => '526145555555']));
registrar_espera($db, array_replace($contacto, ['sede_id' => $ny]));
igual(2, (int) consulta($db, 'SELECT COUNT(*) FROM espera WHERE avisado_en IS NULL')->fetchColumn());
$idEspera = (int) consulta($db, 'SELECT id FROM espera WHERE sede_id = ?', [$chi])->fetchColumn();
marcar_espera_avisada($db, $idEspera);
registrar_espera($db, $contacto);
igual(3, (int) consulta($db, 'SELECT COUNT(*) FROM espera')->fetchColumn());
igual(2, (int) consulta($db, 'SELECT COUNT(*) FROM espera WHERE avisado_en IS NULL')->fetchColumn());

// Vacaciones: el periodo cierra la agenda, respeta otros motivos y se quita completo.
$hoyPrueba = '2027-01-01';
consulta($db, 'DELETE FROM bloqueos');
$antes = disponibilidad($db, $chi, '2027-01', $ahora);
bloquear_dia($db, '2027-01-07', 'Médico');
igual(4, bloquear_periodo($db, '2027-01-05', '2027-01-08', '', $hoyPrueba));
foreach (['2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08'] as $cerrado) {
    igual(false, isset(disponibilidad($db, $chi, '2027-01', $ahora)[$cerrado]));
}
falla('ocupado', fn () => crear_cita($db, array_replace($base, ['fecha' => '2027-01-06']), [], false, $ahora));
igual([['2027-01-05', '2027-01-06', 'Vacaciones'], ['2027-01-07', '2027-01-07', 'Médico'], ['2027-01-08', '2027-01-08', 'Vacaciones']],
    array_map(static fn (array $p): array => [$p['inicio'], $p['fin'], $p['motivo']], periodos_bloqueados($db, $hoyPrueba)));
desbloquear_periodo($db, '2027-01-05', '2027-01-08', 'Vacaciones');
igual('Médico', consulta($db, 'SELECT motivo FROM bloqueos')->fetchColumn());
desbloquear_dia($db, '2027-01-07');
igual($antes, disponibilidad($db, $chi, '2027-01', $ahora));
bloquear_periodo($db, $dia['fecha'], $dia['fecha'], 'Viaje', $hoyPrueba);
igual([$reagendable['id']], array_map(static fn (array $c): int => (int) $c['id'], periodos_bloqueados($db, $hoyPrueba)[0]['citas']));
igual('confirmada', obtener_cita($db, $reagendable['id'])['estado']);
foreach ([['2027-01-08', '2027-01-05'], ['2026-12-01', '2026-12-05'], ['2027-01-05', '2028-06-01'], ['', '2027-01-05']] as [$desde, $hasta]) {
    falla('validacion', fn () => bloquear_periodo($db, $desde, $hasta, '', $hoyPrueba));
}
