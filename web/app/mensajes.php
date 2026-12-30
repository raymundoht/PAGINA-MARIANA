<?php
declare(strict_types=1);

require_once __DIR__ . '/panel.php';

function opciones_mensaje(?string $estado = null): array
{
    $opciones = [
        'confirmar' => 'Confirmar cita',
        'informacion' => 'Pedir más información',
        'proponer' => 'Proponer otra fecha',
        'rechazar' => 'No puedo tomarlo',
        'recordar' => 'Recordatorio',
    ];
    if ($estado !== null && $estado !== 'confirmada') {
        unset($opciones['confirmar'], $opciones['recordar']);
    }
    return $opciones;
}

function fecha_mensaje(string $fecha, string $idioma): string
{
    $dia = new DateTimeImmutable($fecha, new DateTimeZone('UTC'));
    if ($idioma === 'en') {
        return $dia->format('F j, Y');
    }
    if ($idioma === 'fr') {
        $meses = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        return $dia->format('j') . ' ' . $meses[(int) $dia->format('n')] . ' ' . $dia->format('Y');
    }
    return fecha_es($fecha, conAnio: true);
}

function mensaje_cita(array $cita, string $tipo, ?array $propuesta = null): string
{
    ['nombre' => $nombre, 'idioma' => $idioma, 'ciudad' => $ciudad, 'hora' => $hora] = $cita;
    $fecha = fecha_mensaje($cita['fecha'], $idioma);
    $ciudadPropuesta = $propuesta['ciudad'] ?? $ciudad;
    $horaPropuesta = $propuesta['hora'] ?? '[hora]';
    $fechaPropuesta = $propuesta ? fecha_mensaje($propuesta['fecha'], $idioma) : '[fecha]';
    return match ($idioma) {
        'en' => match ($tipo) {
            'confirmar' => "Hi $nombre! It’s Mariana. Your tattoo appointment is confirmed for $fecha at $hora in $ciudad. The price is [precio]. See you soon!",
            'informacion' => "Hi $nombre! It’s Mariana. Could you send me more details about your tattoo idea and a photo of the area?",
            'proponer' => "Hi $nombre! It’s Mariana. Could we do your tattoo in $ciudadPropuesta on $fechaPropuesta at $horaPropuesta instead? Let me know if that works for you.",
            'rechazar' => "Hi $nombre! It’s Mariana. Thank you for sharing your tattoo idea. I can’t take on this project right now.",
            'recordar' => "Hi $nombre! It’s Mariana. A quick reminder about your tattoo appointment in $ciudad on $fecha at $hora. See you soon!",
        },
        'fr' => match ($tipo) {
            'confirmar' => "Bonjour $nombre ! C’est Mariana. Ton rendez-vous de tatouage est confirmé à $ciudad le $fecha à $hora. Le prix est de [precio]. À bientôt !",
            'informacion' => "Bonjour $nombre ! C’est Mariana. Pourrais-tu m’envoyer plus de détails sur ton idée et une photo de la zone à tatouer ?",
            'proponer' => "Bonjour $nombre ! C’est Mariana. Pourrait-on faire ton tatouage à $ciudadPropuesta le $fechaPropuesta à $horaPropuesta ? Dis-moi si cela te convient.",
            'rechazar' => "Bonjour $nombre ! C’est Mariana. Merci de m’avoir présenté ton idée. Je ne peux pas prendre ce projet en ce moment.",
            'recordar' => "Bonjour $nombre ! C’est Mariana. Petit rappel pour ton rendez-vous de tatouage à $ciudad le $fecha à $hora. À bientôt !",
        },
        default => match ($tipo) {
            'confirmar' => "¡Hola, $nombre! Soy Mariana. Tu cita de tatuaje está confirmada en $ciudad el $fecha a las $hora. El precio es [precio]. ¡Nos vemos pronto!",
            'informacion' => "¡Hola, $nombre! Soy Mariana. ¿Me mandas un poco más de información sobre la idea y una foto de la zona?",
            'proponer' => "¡Hola, $nombre! Soy Mariana. ¿Te vendría bien hacer tu tatuaje en $ciudadPropuesta el $fechaPropuesta a las $horaPropuesta? Dime si te queda bien.",
            'rechazar' => "¡Hola, $nombre! Soy Mariana. Gracias por compartir tu idea de tatuaje. Por ahora no puedo tomar el proyecto.",
            'recordar' => "¡Hola, $nombre! Soy Mariana. Te recuerdo tu cita de tatuaje en $ciudad el $fecha a las $hora. ¡Nos vemos pronto!",
        },
    };
}

function mensaje_espera(array $contacto, array $estancia): string
{
    $nombre = $contacto['nombre'];
    $idioma = $contacto['idioma'];
    $ciudad = $estancia['ciudad'];
    $inicio = fecha_mensaje($estancia['fecha_inicio'], $idioma);
    $fin = fecha_mensaje($estancia['fecha_fin'], $idioma);
    $unDia = $inicio === $fin;
    return match ($idioma) {
        'en' => "Hi $nombre! It’s Mariana. I have tattoo dates in $ciudad " . ($unDia ? "on $inicio." : "from $inicio to $fin.")
            . ' Let me know if you’d like to book.',
        'fr' => "Bonjour $nombre ! C’est Mariana. J’ai des disponibilités à $ciudad " . ($unDia ? "le $inicio." : "du $inicio au $fin.")
            . ' Dis-moi si tu souhaites prendre rendez-vous.',
        default => "¡Hola, $nombre! Soy Mariana. Ya tengo fechas en $ciudad, "
            . lcfirst(periodo_es($estancia['fecha_inicio'], $estancia['fecha_fin'], false)) . '. Si quieres una cita, dime.',
    };
}

function editor_whatsapp(string $origen, int $id, string $mensaje, string $tipo = ''): void
{
    ?>
    <form method="post" action="whatsapp.php" class="formulario editor-mensaje" data-editor-mensaje>
        <?php csrf_campo(); ?>
        <input type="hidden" name="<?= e($origen) ?>" value="<?= e($id) ?>">
        <?php if ($tipo !== ''): ?><input type="hidden" name="tipo" value="<?= e($tipo) ?>"><?php endif; ?>
        <label>Mensaje<textarea name="mensaje" rows="5" maxlength="2000" required><?= e($mensaje) ?></textarea></label>
        <?php if (str_contains($mensaje, '[precio]')): ?>
        <p class="aviso-precio">Sustituye [precio] por el importe y la moneda antes de enviarlo.</p>
        <?php endif; ?>
        <?php if (str_contains($mensaje, '[fecha]')): ?>
        <p class="grafito">Completa la fecha y la hora que quieres proponer.</p>
        <?php endif; ?>
        <button class="principal">Abrir WhatsApp</button>
    </form>
    <?php
}
