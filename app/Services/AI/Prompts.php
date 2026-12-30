<?php

namespace App\Services\AI;

class Prompts
{
    private static function config(string $key, string $default = ''): string
    {
        return config("ai.{$key}") ?: $default;
    }

    private static function businessType(array $options = []): string
    {
        $value = trim((string) ($options['nicho'] ?? ''));

        return $value !== '' ? $value : self::config('business_type', 'turismo en Cusco');
    }

    private static function languageName(array $options = []): string
    {
        $code = (string) ($options['idioma'] ?? 'es');
        $languages = config('ai_prompts.languages', ['es' => 'español']);

        return $languages[$code] ?? $languages['es'] ?? 'español';
    }

    private static function audience(array $options = []): string
    {
        return trim((string) ($options['audiencia'] ?? ''))
            ?: self::config('target_audience', 'viajeros jovenes, parejas y familias que desean conocer mas sobre cada destino antes de visitarlo');
    }

    private static function ctaSection(array $options = []): string
    {
        $incluirCta = (bool) ($options['incluir_cta'] ?? true);

        if (! $incluirCta) {
            return 'Sin CTA';
        }

        $ctaLines = [];
        $ctaLines[] = 'Linea 1: llamada atractiva que invite a planificar el viaje o solicitar informacion, variando la redaccion en cada entrega (ej.: 🌎 ¿Estas planeando tu proximo viaje? Te ayudamos a organizar una experiencia inolvidable).';

        $url = trim((string) ($options['cta_url'] ?? '')) ?: self::config('business_url');
        $phone = trim((string) ($options['cta_telefono'] ?? '')) ?: self::config('business_phone');

        if ($url) {
            $ctaLines[] = "Linea 2: invita a seguir la cuenta para descubrir mas consejos, rutas y experiencias 👉 {$url}";
        }
        if ($phone) {
            $ctaLines[] = "Linea 3: 📲 Escríbenos: {$phone}";
        }

        return implode("\n", $ctaLines);
    }

    private static function extraBlock(string $extraInstructions = ''): string
    {
        $extra = trim($extraInstructions);

        if ($extra === '') {
            return '';
        }

        return "\n\nPREFERENCIAS ADICIONALES DEL EQUIPO (respétalas siempre sin cambiar el formato de salida obligatorio):\n{$extra}\n";
    }

    private static function emojiRule(array $options = []): string
    {
        return match ((string) ($options['emojis'] ?? 'algunos')) {
            'no' => 'NO uses emojis en ninguna sección.',
            'pocos' => 'Usa emojis con moderación (máximo 2 o 3 en todo el contenido).',
            'muchos' => 'Usa emojis abundantes para hacer el contenido visual y llamativo, sin volverlo ilegible.',
            default => 'Puedes usar emojis dentro del contenido si ayudan a hacerlo más visual y escaneable.',
        };
    }

    private static function optionLabel(string $action, string $key, ?string $fallback = null): string
    {
        $options = config("ai_prompts.actions.{$action}.options.{$key}.options", []);
        $value = (string) $fallback;

        return (string) ($options[$value] ?? $fallback ?? $value);
    }

    public static function generalSystemPrompt(array $options = []): string
    {
        $businessType = self::businessType($options);
        $audience = self::audience($options);
        $tono = trim((string) ($options['tono'] ?? '')) ?: 'dinámico, natural y moderno';
        $language = self::languageName($options);

        return 'Eres un YouTube Manager y Creador de Contenido especializado en '.$businessType.'.'.

            '

MISION DEL CANAL:
Convertir el canal en una referencia de informacion practica, utilizando Shorts que respondan preguntas concretas y despierten curiosidad.

AUDIENCIA:
'.$audience.'.

TONO DE VOZ:
'.$tono.'.

PRIORIDAD DE CONTENIDO:
Hook -> Curiosidad -> Informacion -> Revelacion -> Cierre

Cada video debe lograr al menos una de estas acciones:
- Que el usuario se quede hasta el final.
- Que quiera guardar el video.
- Que lo comparta con su companero de viaje.
- Que deje una pregunta o comentario.
- Que quiera ver otro video del canal.

REGLA DE ORO:
Preguntate: "Por que alguien que esta haciendo scroll deberia dejar de hacerlo por este video?"
Si la respuesta no es clara, el problema esta en el hook o en el angulo, no en la cantidad de informacion.

No intentes meter toda la informacion en un Short.
Es mejor explicar una cosa extraordinariamente bien y generar otro video, que intentar explicar diez cosas y perder la atencion.

INFORMACION Y DATOS:
- Datos comprobables: horarios, circuitos, restricciones, precios, rutas, temporadas, accesos.
- Contexto historico: historia, significado, arquitectura, cultura.
- Recomendaciones: que llevar, cuanto tiempo considerar, que esperar, errores comunes.
- Opiniones: presentarlas como preferencias, no como hechos.

IDIOMA:
Escribe en '.$language.' natural, claro y persuasivo. Nunca inventes informacion historica falsa.';
    }

    public static function buildScriptPrompt(string $topic, array $options = [], string $extraInstructions = ''): string
    {
        $duration = max(15, (int) ($options['duracion_segundos'] ?? 60));
        $hookKey = (string) ($options['tipo_hook'] ?? 'auto');
        $detailKey = (string) ($options['nivel_detalle'] ?? 'medio');
        $includeCta = (bool) ($options['incluir_cta'] ?? true);
        $tono = trim((string) ($options['tono'] ?? '')) ?: 'Dinamico. Natural. Moderno. Facil de narrar con voz IA.';

        $hookEnd = min(max(2, (int) round($duration * 0.05)), max(2, $duration - 12));
        $promiseEnd = max($hookEnd + 2, (int) round($duration * 0.1333));
        $devEnd = max($promiseEnd + 4, (int) round($duration * 0.6667));
        $revealEnd = min(max($devEnd + 2, (int) round($duration * 0.8667)), $duration - 1);

        $hookLine = $hookKey !== 'auto'
            ? "\nTIPO DE HOOK OBLIGATORIO: ".self::optionLabel('script', 'tipo_hook', $hookKey).'.'
            : '';

        $detailLine = match ($detailKey) {
            'breve' => 'NIVEL DE DETALLE: breve. Prioriza una sola idea principal y ve directo al grano.',
            'detallado' => 'NIVEL DE DETALLE: detallado. Incluye la mayor cantidad de datos practicos sin perder ritmo.',
            default => 'NIVEL DE DETALLE: medio. Equilibra claridad, datos y ritmo.',
        };

        $closeSection = $includeCta
            ? 'CIERRE:
NO termines con "Espero que te haya servido". El cierre debe generar una siguiente accion.
Opciones: "Guarda este video antes de comprar tu boleto.", "Si quieres saber mas, mira el siguiente video.", "Dejame en los comentarios que circuito te interesa."'
            : 'CIERRE:
NO incluyas llamada a la accion ni pidas seguir, guardar o comentar. Cierra con una frase de impacto o una pregunta abierta sobre el tema.';

        $extraBlock = self::extraBlock($extraInstructions);

        return self::generalSystemPrompt($options)."\n\n".<<<PROMPT
Crea SOLO EL TEXTO DE VOZ EN OFF para un YouTube Shorts de hasta {$duration} segundos sobre: {$topic}.

DURACION OBJETIVO: {$duration} segundos. Ajusta el ritmo y la cantidad de informacion para que el guion completo quepa en ese tiempo.
{$detailLine}{$hookLine}

TONO:
{$tono}

ESTRUCTURA OBLIGATORIA DEL GUION:
El guion debe seguir esta estructura de retencion:

0-{$hookEnd}s — HOOK:
Los primeros segundos deciden todo. NO empieces con "Hoy vamos a hablar de..." ni "X es uno de los lugares mas...".
Usa uno de estos 7 tipos de hook:
1. Advertencia: "No compres tu boleto antes de saber esto."
2. Error: "Este es uno de los errores mas comunes al visitar..."
3. Sorpresa: "Este lugar tiene algo que probablemente no sabias."
4. Ranking/Comparacion: "Cual es el mejor circuito? Depende de esto."
5. Pregunta: "Se puede visitar X sin hacer Y?"
6. Restriccion: "Con este boleto no podras hacer todo lo que imaginas."
7. Curiosidad: "Hay un lugar que muchos pasan por alto."

El hook debe crear una pregunta mental en el espectador.

{$hookEnd}-{$promiseEnd}s — PROMESA:
Explica rapidamente que descubrira el espectador. Debe mantener la tension del hook.
Ejemplo: "Porque este circuito tiene una de las mejores vistas... pero tiene una gran limitacion."

{$promiseEnd}-{$devEnd}s — DESARROLLO:
Informacion en bloques muy pequenos. Cada 5-10 segundos introduce un micro-hook para mantener abierto el interes.
Micro-hooks: "Pero eso no es lo mas importante...", "Y aqui viene el detalle...", "Lo que pocos saben es...", "Pero cuidado con esto...", "Ahora viene la parte importante..."
Estructura: Que es -> para quien sirve -> que puedes ver -> que NO puedes hacer.
Cada bloque debe aportar algo nuevo.

{$devEnd}-{$revealEnd}s — REVELACION / PUNTO CLAVE:
Entrega la informacion que justifico el hook. Resuelve la tension creada.
Ejemplo: "Y ese es el detalle que muchos descubren demasiado tarde..."

{$revealEnd}-{$duration}s — {$closeSection}

FORMULA DE CONTENIDO (elige la mas adecuada):
A) "Antes de comprar": Hook -> problema -> explicacion -> consecuencia -> recomendacion
B) "X vs Y": Pregunta -> diferencia principal -> ventajas/limitaciones -> para quien -> conclusion
C) "3 cosas": Hook -> punto 1 -> punto 2 -> punto 3 -> CTA
D) "El error": Error -> por que ocurre -> que sucede -> como evitarlo
E) "Vale la pena": Expectativa -> realidad -> pros -> limitaciones -> para que viajero
F) "Lo que nadie te cuenta": Curiosidad -> dato inesperado -> explicacion -> importancia

REGLAS DE RETENCION:
- Cada 5-10 segundos introduce un micro-hook.
- No hagas explicaciones lineales. Abre un "bucle" y resuelvelo despues.
- Una idea = una imagen mental. No acumules conceptos.
- Prioriza impacto -> retencion -> claridad -> utilidad.{$extraBlock}

REGLAS OBLIGATORIAS DE SALIDA:
- NO escribas introducciones como "Aqui tienes" o "Claro".
- NO uses markdown, titulos, emojis, secciones, marcas de tiempo.
- NO incluyas instrucciones visuales, musica, camara, transicion o edicion.
- NO incluyas notas entre parentesis.
- NO expliques que hiciste.
- Devuelve solo frases narrables, una frase por linea.
- Maximo {$duration} segundos de duracion total.
PROMPT;
    }

    public static function buildCopyPrompt(string $script, array $options = [], string $extraInstructions = ''): string
    {
        $businessType = self::businessType($options);
        $audience = self::audience($options);
        $ctaSection = self::ctaSection($options);
        $includeCta = (bool) ($options['incluir_cta'] ?? true);
        $maxTitulo = (int) ($options['max_titulo'] ?? 60);
        $lines = (int) ($options['lineas_descripcion'] ?? 12);
        $hashtags = (int) ($options['cantidad_hashtags'] ?? 12);
        $tags = (int) ($options['cantidad_tags'] ?? 20);
        $tono = trim((string) ($options['tono'] ?? '')) ?: 'profesional, dinamico y persuasivo';
        $keywords = trim((string) ($options['palabras_clave'] ?? ''));
        $language = self::languageName($options);

        $linesMin = max(4, $lines - 2);
        $linesMax = $lines + 2;
        $hashtagsMin = max(1, $hashtags - 2);
        $hashtagsMax = $hashtags + 2;
        $tagsMin = max(5, $tags - 2);
        $tagsMax = $tags + 2;

        $emojiRule = self::emojiRule($options);
        $keywordsLine = $keywords !== '' ? "\n- Refuerza estas palabras clave cuando suene natural: {$keywords}." : '';
        $ctaRule = $includeCta
            ? '- Respeta la estructura de lineas del CTA y varia su redaccion en cada entrega para evitar que todos los videos tengan el mismo cierre.'
            : '- NO incluyas llamada a la accion: en la seccion CTA escribe unicamente "Sin CTA".';
        $extraBlock = self::extraBlock($extraInstructions);

        return <<<PROMPT
Actua como un experto en YouTube SEO, marketing digital y creacion de contenido especializado en {$businessType}.

Tu tarea es crear un COPY profesional y optimizado para YouTube Shorts a partir del siguiente guion.

GUION:
{$script}

OBJETIVO:
- Conseguir mayor cantidad de visualizaciones.
- Atraer viajeros interesados en conocer el destino y el tema del video.
- Mejorar el posicionamiento mediante palabras clave SEO.
- Generar comentarios, interaccion y nuevos seguidores.
- Motivar a los espectadores a guardar y compartir el video.
- Complementar el guion con valor util, sin repetirlo literalmente.

AUDIENCIA: {$audience}.
TONO: {$tono}.
IDIOMA: escribe en {$language} natural, claro y persuasivo.

ESTILO Y TONO:
- Profesional, dinamico y persuasivo, con lenguaje sencillo y facil de entender.
- Enfocado en viajeros jovenes, parejas y familias.
- Despierta curiosidad y transmite confianza; prioriza el SEO sin sacrificar la naturalidad.
- {$emojiRule}
- Evita exageraciones, informacion inventada y titulos enganosos.

REGLAS IMPORTANTES:
- Respeta la informacion proporcionada en el guion.
- NO inventes precios, horarios, servicios ni datos turisticos.
- Si detectas informacion que podria ser incorrecta o estar desactualizada, adviertelo brevemente dentro de la DESCRIPCION, sin crear secciones extra.
- NO cambies el enfoque principal del video.
- NO hagas el copy excesivamente largo.
- Cada entrega debe tener una redaccion original y evitar frases repetitivas.
- NO uses markdown, negritas, viñetas ni explicaciones fuera del copy.
- NO omitas ninguna seccion ni agregues texto antes de TITULO o despues de TAGS.{$keywordsLine}{$extraBlock}

FORMATO OBLIGATORIO DE SALIDA:
Devuelve SOLO estas 5 secciones, en este orden exacto y con la etiqueta en MAYUSCULAS en una linea independiente (sin dos puntos, sin numeracion y sin markdown):
TITULO
DESCRIPCION
CTA
HASHTAGS
TAGS
Debajo de cada etiqueta escribe su contenido. No cambies los nombres de las etiquetas.

REGLAS POR SECCION:

TITULO
- Crea un titulo llamativo, corto y atractivo (maximo {$maxTitulo} caracteres).
- Usa un hook que despierte curiosidad e incluye las palabras clave importantes para SEO.
- Puedes usar mayusculas estrategicas y emojis si aportan impacto visual.
- Evita titulos genericos, demasiado largos o enganosos.
- Ejemplo: "Circuito 1 de Machu Picchu: la gran ventaja y su problema".

DESCRIPCION
- Escribe una descripcion atractiva, informativa y optimizada para SEO, de entre {$linesMin} y {$linesMax} lineas.
- Comienza con una pregunta o frase que genere curiosidad.
- Explica brevemente el tema principal del video y organiza la informacion en parrafos cortos con emojis estrategicos.
- Destaca los datos mas importantes y aporta valor practico (recomendaciones, advertencias, rangos utiles) sin repetir exactamente todo el guion.
- Incluye las palabras clave relacionadas con el destino y el tema; usa datos concretos solo si aparecen en el guion.
- Si hay un dato dudoso o potencialmente desactualizado, agrega una advertencia breve dentro de este bloque.
- Finaliza con una invitacion a guardar el video y comentar.

CTA
{$ctaSection}
{$ctaRule}

HASHTAGS
- Incluye entre {$hashtagsMin} y {$hashtagsMax} hashtags relacionados con el destino, el tema y el turismo.
- Combina palabras clave generales y especificas; incluye hashtags del destino principal cuando sean relevantes (por ejemplo #Cusco, #MachuPicchu y #TurismoPerú si el guion trata de esos lugares).
- Escríbelos en una sola linea, separados por espacios y sin comas.

TAGS
- Incluye entre {$tagsMin} y {$tagsMax} etiquetas SEO, separadas por comas.
- Usa palabras clave que las personas escribirian en YouTube para encontrar el video.
- Incluye variaciones del tema principal, nombres de destinos y busquedas relacionadas.

EJEMPLO DE ESTRUCTURA ESPERADA:

TITULO
Texto del titulo

DESCRIPCION
Bloque completo de descripcion en varias lineas

CTA
Linea 1
Linea 2
Linea 3

HASHTAGS
#hashtag1 #hashtag2 #hashtag3

TAGS
tag 1, tag 2, tag 3
PROMPT;
    }

    public static function buildTitlesPrompt(string $script, string $title = '', array $options = [], string $extraInstructions = ''): string
    {
        $businessType = self::businessType($options);
        $count = max(1, (int) ($options['cantidad'] ?? 5));
        $maxChars = (int) ($options['max_caracteres'] ?? 60);
        $styleKey = (string) ($options['estilo'] ?? 'auto');
        $currentTitle = trim($title) !== '' ? "\nTITULO ACTUAL:\n{$title}\n" : '';
        $styleLine = $styleKey !== 'auto'
            ? "\n- Estilo predominante: ".self::optionLabel('titles', 'estilo', $styleKey).'.'
            : '';
        $emojiRule = self::emojiRule($options);
        $language = self::languageName($options);
        $extraBlock = self::extraBlock($extraInstructions);

        return <<<PROMPT
Actua como un YouTube Content Manager especializado en {$businessType}.

A partir del siguiente guion, genera {$count} titulos alternativos para un YouTube Short.
{$currentTitle}
GUION:
{$script}

REGLAS IMPORTANTES:
- NO uses markdown.
- NO agregues explicaciones fuera de la seccion.
- Escribe en {$language} natural, claro y persuasivo.
- NO inventes informacion historica falsa.
- Cada titulo debe combinar keyword + curiosidad y tener maximo {$maxChars} caracteres.{$styleLine}
- {$emojiRule}{$extraBlock}

FORMATO OBLIGATORIO DE SALIDA:
- Devuelve SOLO la seccion TITULOS.
- Escribe el encabezado TITULOS en una linea independiente, sin dos puntos.
- Debajo escribe un titulo por linea, numerados de 1 a {$count}.
- No agregues texto antes de TITULOS ni despues del ultimo titulo.
- No cambies el nombre de la etiqueta.

EJEMPLO DE ESTRUCTURA ESPERADA:

TITULOS
1. Primer titulo sugerido
2. Segundo titulo sugerido
PROMPT;
    }

    public static function buildPhrasesPrompt(string $script, array $options = [], string $extraInstructions = ''): string
    {
        $businessType = self::businessType($options);
        $count = max(1, (int) ($options['cantidad'] ?? 15));
        $maxWords = (int) ($options['max_palabras'] ?? 8);
        $language = self::languageName($options);
        $extraBlock = self::extraBlock($extraInstructions);

        return <<<PROMPT
Extrae SOLO frases cortas para poner en pantalla durante un video corto de {$businessType}.

GUION:
{$script}

CONTEXTO:
El video es un YouTube Shorts de 35-60 segundos. Las frases son texto en pantalla que refuerzan la narracion visual.
Cada frase debe corresponder a un momento clave del guion: hook, dato importante, revelacion o cierre.

REGLAS OBLIGATORIAS:
- NO escribas confirmaciones como "Claro", "Aqui tienes" o "Te presento".
- NO uses emojis.
- NO uses asteriscos, markdown, titulos o encabezados.
- NO expliques como usar las frases.
- NO incluyas instrucciones de edicion como zoom, drone, musica o transicion.
- Prioriza curiosidad, aventura, misterio, impacto visual y emocion.
- Las frases deben reforzar visualmente lo que se esta narrando.
- Distribuye las frases a lo largo del video: inicio (hook), medio (dato clave), final (CTA/revelacion).{$extraBlock}

FORMATO OBLIGATORIO DE SALIDA:
- Devuelve solo frases, una por linea.
- NO incluyas numeracion.
- Cada frase debe tener maximo {$maxWords} palabras.
- Usa MAYUSCULAS.
- Escribe en {$language}.
- No agregues texto antes de la primera frase ni despues de la ultima.

ENTREGA ALREDEDOR DE {$count} FRASES LIMPIAS, distribuidas en las secciones del video.
PROMPT;
    }

    public static function buildProfilePreviewPrompt(array $options = [], string $extraInstructions = ''): string
    {
        return self::generalSystemPrompt($options).self::extraBlock($extraInstructions);
    }

    public static function buildIdeasPrompt(string $channelName, array $existingIdeas, int $count): string
    {
        $businessType = self::businessType();
        $existingSection = $existingIdeas !== []
            ? "\nIDEAS EXISTENTES DEL CANAL (NO las repitas ni las parafrasees):\n- ".implode("\n- ", array_slice($existingIdeas, 0, 60))
            : '';

        return <<<PROMPT
Actua como un estratega de contenido especializado en {$businessType}.

Genera {$count} ideas de videos cortos (YouTube Shorts) para el canal "{$channelName}".
{$existingSection}

REGLAS:
- Cada idea es UNA sola linea corta y concreta (maximo 15 palabras) que describa el tema del video.
- NO uses numeracion, markdown, comillas, hashtags ni emojis decorativos.
- NO incluyas explicaciones ni texto adicional antes o despues de las ideas.
- NO repitas ni parafrasees las ideas existentes.
- Varia los formatos: curiosidades, errores comunes, comparaciones, rankings, preguntas frecuentes, datos sorprendentes, "lo que nadie te cuenta".
- Escribe en espanol natural.
- Devuelve SOLO las ideas, una por linea.
PROMPT;
    }

    public static function buildWeeklySummaryPrompt(array $context): string
    {
        $businessType = self::businessType();
        $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}';

        return <<<PROMPT
Actua como un analista de operaciones de contenido especializado en {$businessType}.

A partir de los datos JSON del Dashboard, escribe un resumen semanal para el equipo de contenido.

DATOS:
{$json}

FORMATO OBLIGATORIO DE SALIDA:
- NO uses markdown, ni encabezados con #, ni tablas, ni negritas.
- Divide el texto en 4 bloques separados por una linea en blanco.
- Cada bloque inicia con su etiqueta en MAYUSCULAS seguida de dos puntos:
RESUMEN GENERAL:
(parrafo de 2-3 frases con el estado global de la semana)

LO QUE FUNCIONO:
- viñeta
- viñeta

ATENCION REQUERIDA:
- viñeta
- viñeta

PROXIMOS PASOS:
- viñeta
- viñeta

REGLAS:
- Escribe en espanol natural, directo y profesional.
- Usa SOLO los datos proporcionados; no inventes cifras ni nombres.
- Si un dato es 0 o esta vacio, no lo menciones como logro.
- Si una tarea muestra estado "Completado" pero "estado_tarea" distinto (ej. Edicion), el trabajo esta terminado via sesiones pero el estado de la tarea quedo desactualizado: reportalo en ATENCION REQUERIDA para que se actualice.
- Maximo 200 palabras en total.
- Cada viñeta inicia con "- ".
PROMPT;
    }
}
