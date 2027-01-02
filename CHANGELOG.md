# Changelog

Todos los cambios notables de este proyecto se documentan en este archivo.

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/), y este
proyecto usa [Versionado Semántico](https://semver.org/lang/es/).

## [Unreleased]

### Mejoras de enero de 2027

**Nuevo**

- **Apuntar partidas a mano**, desde la ficha del juego o desde Partidas, con fecha, veces y
  duración. Solo esas se pueden corregir o borrar: las importadas mandan en BGG, y una
  reimportación nunca toca las apuntadas aquí.
- **Cuánto se ha jugado cada juego**: la colección y el selector ordenan por número de partidas o
  por la última, y la colección filtra por estado y por los que siguen sin estrenar.
- **Buscar en BGG por nombre** al añadir un juego; antes había que conocer su número.
- **La ficha enseña todos los datos**: jugadores, duración, edad, complejidad, nota, puesto en BGG,
  partidas, categorías, mecánicas y el enlace a BGG.
- **Selector**: filtro por complejidad, botón "elige por mí" y otro para quitar los filtros. Estos
  se conservan al cambiar de página.
- **Sesiones abiertas** en el perfil: qué dispositivos hay dentro y cerrar uno o todos los demás.
- **Descargar tus datos** en CSV (colección) o JSON (todo lo que se guarda).
- **Ficha de un amigo** con las mismas estadísticas que las partidas propias.
- **Vista previa** al compartir la dirección de la app, y accesos directos en el icono instalado.

**Corregido**

- **Un solo dato absurdo en BGG** (una ficha con 60.000 minutos, un nombre larguísimo) tumbaba la
  importación entera en PostgreSQL. Ahora se descarta ese dato.
- **Los juegos no se quedan sin detalles si BGG limita las peticiones**: cada bloque se reintenta, y
  una importación cortada sigue por donde iba.
- **Añadir el mismo juego dos veces a la vez** daba un error 500; dos cambios en el mismo segundo
  podían no verse hasta el siguiente; una traducción fallida gastaba una de las del día.
- **Los avisos de amistad llegan en el idioma de quien los recibe**, no en el de quien los envía.
- La app funciona con el almacenamiento del navegador bloqueado (antes, pantalla en blanco), y los
  errores dicen si lo que falla es la conexión.

**Rendimiento**

- **Las listas de partidas usan la portada pequeña de BGG**: la original pesa unos 630 KB de media
  (hasta 3,2 MB) para verse a 56 px. Las fichas que ya había la reciben en la siguiente importación.

**Accesibilidad**

- Cada página tiene su título y, al navegar, el lector de pantalla la anuncia; enlace para saltar al
  contenido; pestañas y sugerencias de etiquetas con las flechas del teclado; el foco no se pierde al
  abrir y cerrar formularios; los botones repetidos dicen a qué juego o persona se refieren.
- Contraste corregido en enlaces y etiquetas de color, en los dos temas.

**Seguridad y pruebas**

- `Cross-Origin-Opener-Policy`, y los enlaces públicos de colección piden no salir en buscadores.
- Pruebas de principio a fin nuevas: partidas, sesiones, descarga de datos y que ninguna pantalla se
  desborde a lo ancho entre 320 y 1280 px.

### Segunda revisión de enero de 2027

- **"Reimportar todo el historial" ya no puede borrar partidas buenas.** Si BGG devolvía una
  página vacía o cortada a mitad, se tomaba por la última y se borraban todas las de detrás (en
  la prueba, 150 de 250). Ahora solo se quita algo si han llegado tantas partidas como anuncia
  BGG; si no, se sigue con las demás páginas y se avisa de que el historial no vino completo.
- **Una segunda cuenta de BGG trae su historial entero**, no solo su última semana.
- **Los juegos añadidos con "Rellenar desde BGG" tienen modo** (cooperativo, competitivo,
  campaña), sacado de sus etiquetas: antes se guardaban sin ninguno y no salían al filtrar. Lo
  que se marque a mano se respeta.
- **La importación de la colección sigue en cualquier pantalla** y avisa al terminar; antes se
  quedaba parada al salir de Importar. Opción nueva para quitar los juegos que ya no estén en BGG.
- **Los buscadores no distinguen acentos**: "senor" encuentra "El Señor de los Anillos".
- **El perfil no se puede guardar en blanco.** Si la cuenta no cargaba, guardar borraba el usuario
  de BGG y las opciones de privacidad; ahora ofrece reintentar.
- **"Olvidé mi contraseña" responde igual aunque falle el correo.** Daba 500 solo si la cuenta
  existía, lo que revelaba qué correos están registrados.
- Un CSV guardado con Excel (con BOM) se importa; "Cargar más" partidas ya no esconde la lista si
  falla; guardar un juego abierto desde un enlace vuelve a la colección; los errores del perfil y
  de la ficha dicen si es la conexión; las partidas con fecha inválida no se cuentan como importadas.
- **CI**: las pruebas en PostgreSQL bloquean el despliegue.

### Revisión de enero de 2027

- **Las colecciones muy grandes ya se importan.** PostgreSQL admite 65.535 valores por
  sentencia y las parejas juego-mecánica iban todas en una: con unos 4.000 juegos fallaba la
  importación entera (SQLite, el de los tests, no tiene ese límite). Van por lotes, igual que
  los juegos nuevos de las partidas y el estado de cada juego.
- **Una partida con fecha futura ya no bloquea las importaciones.** La importación pide a BGG
  desde la última partida guardada: una apuntada por error en 2030 hacía que no llegara
  ninguna más.
- **"Reimportar todo el historial" quita las partidas que se borraron en BGG**, y dice cuántas.
  Antes se quedaban contando en las estadísticas. Solo las de la cuenta que se importa
  (`plays.bgg_username`, nuevo) y nunca si BGG no devuelve ninguna.
- **Después de importar se ve la colección nueva.** Si la app se había abierto directamente en
  Importar, seguía enseñando la de antes. Tampoco desaparece un juego añadido mientras la lista
  todavía se estaba cargando.
- **Cambiar deprisa de un amigo a otro** ya no deja la colección o las partidas del primero bajo
  el nombre del segundo.
- **Cerrar sesión es inmediato**, sin esperar al servidor, y cancela lo que estuviera cargando.
- **Los errores dicen qué pasa.** Importar enseña el motivo que da el servidor ("ese usuario no
  existe", "ya hay una importación en marcha"), y el inicio de sesión, el registro y la
  contraseña distinguen la falta de conexión de unos datos mal escritos.
- **El filtro de jugadores de la colección pública funciona como el de "¿A qué jugamos?"**:
  cuenta las expansiones y no esconde los juegos de los que BGG no da el número.
- **Una búsqueda o un identificador mal formados** responden 422 o 404, no un 500.
- **CI**: Prettier, las pruebas e2e bloquean el despliegue, el aviso a Render se reintenta y
  Dependabot deja de proponer saltos mayores. Dependencias al día, sin avisos.

### Auditoría de diciembre (2.ª parte)

- **El alta manual con `bgg_id` toma los datos de BGG.** El catálogo es compartido: quien
  daba de alta primero un `bgg_id` fijaba la ficha que heredaban los demás, así que un alta
  a mano podía dejar un juego real con nombre o datos inventados para todos. Ahora un
  `bgg_id` nuevo se consulta a BGG (normalmente ya en caché por "Rellenar desde BGG") y sus
  datos mandan; un id que BGG no conoce se rechaza, y si BGG no responde el juego se guarda
  como ficha propia sin `bgg_id`. Cambiar el `bgg_id` al editar hace la misma consulta.
- **Límites propios para lo que llama a BGG o manda correos:** alta y edición de juegos
  (30/min), el CSV de BGG con un máximo de 5.000 filas, y el correo de solicitud de amistad
  como mucho una vez al día por pareja (enviar, cancelar y reenviar en bucle daba unos 360
  correos por hora a la misma persona).
- **Contraste del ámbar en los dos temas.** Como texto se quedaba en 3,2:1 en el tema claro y,
  de fondo con texto blanco encima, en 3,2:1 (claro) y 2,2:1 (oscuro): el botón "Bloquear" y
  la etiqueta "Lo quiero". Nuevos `--color-accent-text` y `--color-accent-solid`, y la
  etiqueta ya no hereda la sombra de la portada, que oscurecía su fondo.
- **Más arreglos de accesibilidad** que encontró axe: el texto del aviso de verificación
  (4,4:1), el texto de las opciones no elegidas del control segmentado (4,3:1), el asa del
  índice A-Z (un `aria-label` sin rol) y el nombre accesible del botón de orden, que no
  incluía su texto visible ("A → Z").
- **Al iniciar sesión se vuelve a la página pedida** (p. ej. el enlace a un amigo), no a la
  colección. Solo se sigue `?redirect=` si es una ruta de la propia app.
- **Las transiciones entre pantallas abortadas ya no llegan a Sentry** (mismo arreglo que en
  MIRA: con la pestaña en segundo plano el navegador las cancela con un `InvalidStateError`).
- **Al llegar al límite diario de traducciones**, el modal muestra ese mensaje y no el error
  genérico.
- **Nuevas pruebas end-to-end (de 6 a 10):** dos cuentas se hacen amigas y comparan
  colecciones, una importación de CSV desde la interfaz, y accesibilidad WCAG 2.1 AA con axe
  en tema claro y oscuro (login, registro, privacidad, colección pública, colección,
  "¿A qué jugamos?", partidas, importar, perfil, amigos, el detalle de un amigo, añadir y
  editar juego, la página 404 y el detalle de un juego). El API de los e2e ya no recibe las
  claves de BGG ni de DeepL del `.env` local.

### Auditoría de diciembre

- **Las peticiones al API tienen tiempo máximo.** Axios espera para siempre por defecto: una
  conexión muerta tras un rato inactiva dejaba un guardado en "Guardando..." sin salida.
  45 s por defecto (cubre el arranque en frío de Render); las importaciones de CSV y de
  partidas de BGG, que el servidor puede tardar minutos en atender, 330 s.
- **Límite diario de traducciones con DeepL.** El límite por minuto dejaba que cualquier
  cuenta recorriera el catálogo compartido y gastara la cuota mensual de DeepL de todos.
  Ahora, 100 traducciones nuevas por usuario y día (lo ya traducido no cuenta).
- La búsqueda de amigos limita el email y el usuario de BGG a 255 caracteres.
- **Guardar el perfil tiene su propio límite (20 por minuto).** Cada cambio de usuario de
  BGG consulta su avatar a BGG, y la ruta solo tenía el límite general de 300/min: bastaba
  para que BGG bloqueara la IP del servidor y fallaran las importaciones de todos.
- **El avatar de BGG solo se guarda si es una URL `https`**, ya que se pinta tal cual en un
  `<img>` (nada de `http:`, `data:` o `javascript:`).
- **El campo de búsqueda de amigos tiene nombre accesible** (antes solo un placeholder, que
  desaparece al escribir).
- Nuevo test que comprueba que español e inglés tienen las mismas claves de traducción.
- Revisado sin cambios: claves de traducción usadas en el código (todas existen), índices de
  las 15 claves foráneas, consultas de estadísticas (agregadas, sin N+1), cambio de
  contraseña y de email, restablecer contraseña y lo que se escribe en los logs.
- Dependencias: 43 avisos de seguridad de `composer audit` (Laravel, Symfony, Guzzle,
  Carbon...) y 2 críticos de `npm audit` (Vite).

### Revisión y auditoría de noviembre (2.ª parte)

- **`translations:sync` más robusto.** Un 200 de producción sin lista `data` (p. ej.
  la página de arranque de Render) ya no se toma por "no hay traducciones" y
  empuja todo el catálogo: el comando falla. Los envíos van de 200 en 200 (el
  endpoint admite 200 por petición y 20.000 caracteres por descripción), una sola
  consulta `Game::translated()` para el comando y el endpoint, el endpoint lee filas
  simples y la parte local solo toca los juegos sin descripción. Los errores explican
  el 403, el 404 y el 429.
- **Dependencias:** Laravel 12.71 y Symfony actualizados (15 avisos de `composer
  audit`, entre ellos inyección de cabeceras de correo); `composer audit` pasa a
  un trabajo aparte del CI, como el de npm.
- **Login:** límite por IP **y** por email (cambiar de IP ya no permite probar
  contraseñas de una cuenta sin tope).
- **Importación CSV con valores fuera de rango:** un `avgweight` de 12, un nombre
  de 300 caracteres o un `objectid` mayor que un entero de 32 bits abortaban toda la
  importación con un 500 en PostgreSQL (SQLite lo toleraba y los tests no lo veían).
  Ahora el dato se ignora, el nombre se recorta a 255 y la fila con id imposible se
  salta.
- **Estadísticas:** solo se leen las partidas de los 12 meses que se muestran, no
  todo el historial.
- La búsqueda de partidas trata `%` y `_` como texto, no como comodines; mecánicas y
  categorías admiten 30 por juego; dos altas simultáneas del mismo `bgg_id` ya no dan
  500 (la segunda reutiliza la fila); cambiar el email es una sola escritura (una
  caída entre dos ya no deja el email nuevo como verificado).
- **CI corregido:** el trabajo `composer audit` que se añadió fallaba siempre ("No
  installed packages found": no instala las dependencias); ahora usa `composer audit
  --locked`. Se añade además un trabajo **Backend on PostgreSQL** (informativo, no bloquea
  el despliegue) que pasa toda la suite contra un PostgreSQL real, como ya hacía PequeDex:
  los rangos de columna son el tipo de fallo que SQLite no ve. En local la suite completa
  pasa en PostgreSQL salvo un test que simula una segunda conexión dentro de la misma
  transacción (se salta en PostgreSQL).
- **Borrar la cuenta** (`DELETE /user`, pide la contraseña actual): borra tokens,
  colección, partidas, enlaces, amistades y bloqueos (claves foráneas en cascada). Botón
  en Perfil con aviso y confirmación de contraseña.
- **Emails sin distinguir mayúsculas:** se normalizan a minúsculas al registrar, entrar,
  recuperar y editar, y el login encuentra las cuentas antiguas. Una migración pasa los
  existentes a minúsculas y crea un índice único sobre `lower(email)` (si hubiera dos
  cuentas que solo difieren en mayúsculas, no toca nada) más un índice sobre
  `lower(bgg_username)`. El login calcula un hash aunque el email no exista.
- **Importación de partidas con concurrencia acotada:** cada una ocupaba un trabajador del
  servidor (4 en total) hasta 5 minutos. Ahora una por persona (429) y como mucho 2 a la vez
  en todo el sistema (503 con aviso), para que la API siga respondiendo.
- **Amigos:** con dos cuentas con el mismo `bgg_username` no se elige ninguna al azar; el
  correo de solicitud solo se envía si quien la manda tiene el email verificado.
- `image_url` de un juego debe ser `https`; se borran las importaciones BGG de más de 30
  días y los tokens caducados de quien inicia sesión (no hay planificador en Render).
- **Decidido sin cambiar:** el registro sigue diciendo "email ya registrado" (se acepta la
  enumeración de cuentas; el límite de 6/min por IP y el email de recuperación sin
  revelar nada cubren lo grave).
- **Token del enlace público guardado como hash (sha256):** quien lea la base de datos o una
  copia de seguridad ya no reconstruye los enlaces vigentes. Una migración hashea los
  existentes (siguen valiendo). El token solo se muestra al crear o regenerar el enlace; tras
  recargar, la pantalla pide generar uno nuevo para verlo.
- **`CF-Connecting-IP` comprobado en producción (2026-11-29):** Cloudflare rechaza con 403
  cualquier petición con esa cabecera falsificada, así que los límites por IP no se pueden
  esquivar así (probado en LudoDex y PequeDex).
- **Pendiente:** pasar las importaciones largas
  a una cola real; `bgg_id` falso en el catálogo compartido (solo se ha limitado `image_url`).

### Revisión de noviembre: detalles de la colección, partidas y web

- **Corregido: un 403 falso al guardar sin cambios un juego compartido** con
  peso o valoración enteros (3, 8): el modelo los tiene como `float` (3.0) y la
  web reenvía el entero, y `3.0 === 3` es falso, así que se tomaba por una
  edición del catálogo.
- **Partidas con un orden estable entre páginas:** se ordenaban solo por fecha
  y, con varias partidas el mismo día, PostgreSQL podía repetir o saltarse
  alguna al cargar más. Ahora desempata por id (propias y de un amigo).
- **El contador de visitas de un enlace público es atómico** (`UPDATE ... SET
  views_count = views_count + 1`): dos visitas a la vez ya no se pisan.
- **Buscar a un amigo por email ya no distingue mayúsculas** (el usuario de BGG
  ya no lo hacía).
- **Los mensajes propios de la app también salen en inglés** ("ya tienes este
  juego", "un juego no puede ser expansión de sí mismo"): solo existían en
  español y el inglés enseñaba la clave.
- **Búsquedas que se perdían:** escribir en la búsqueda de partidas (propias o
  de un amigo) mientras había una petición en curso guardaba el término pero no
  lo pedía nunca; ahora se pide al acabar la que corre. Al volver a Partidas el
  cuadro conserva el término que filtra la lista.
- **"¿A qué jugamos?":** un juego que un amigo tiene y yo solo tengo en la
  lista de deseos no salía nunca; un amigo desmarcado (o "Solo") cuya respuesta
  llegaba tarde seguía aportando juegos; y un género elegido que desaparecía
  dejaba el filtro activo tras un desplegable en blanco.
- **Vista pública:** vaciar el campo "Jugadores" ocultaba todos los juegos.
- **Aviso de servidor despertando:** ya no se queda fijo si la petición falla
  sin respuesta (sin red). Y una pestaña abierta antes de un despliegue, al pedir
  un trozo que ya no existe, se recarga una vez en vez de no hacer nada.
- **CI y documentación:** el CI prueba con PHP 8.3 (el de producción); la
  prueba e2e ya no puede apuntar a otra base de datos si hay un `DB_URL` en el
  entorno; el README ya no dice que los tests corren también en PostgreSQL
  (solo SQLite) ni que el token de Gmail caduca cada 7 días.

- **Dependencias:** `npm audit fix` actualiza `follow-redirects` (aviso alto:
  las cabeceras sensibles podían seguir una redirección) y varias herramientas
  de desarrollo (typescript-eslint, minimatch...); `npm audit` de producción
  vuelve a 0.

- **Arreglado: `translations:sync` estaba roto.** Leía `description_es` de
  `GET /games`, que ya no lo devuelve (las descripciones se piden aparte), y
  abortaba con "Undefined array key" en el primer juego con `bgg_id`; su test lo
  tapaba simulando una respuesta que la API real ya no manda. Ahora usa un
  endpoint nuevo solo para el dueño, `GET /api/games/translations`
  (`bgg_id` + `description_es` de los juegos traducidos, 6/minuto), y el test
  simula esa respuesta.

**Pendiente de decidir (no tocado):** los emails se guardan tal cual se escriben (login y recuperación
distinguen mayúsculas); la API de Gmail se llama de forma síncrona y sin caché
del token; el token de sesión no se sincroniza entre pestañas; y la función de
vista previa de Cloudflare espera 4 s a una API que puede tardar 50 s al
despertar.

### Revisión de noviembre: PostgreSQL, importaciones de BGG y límites

- **Corregido: los contadores del límite de peticiones se compartían entre
  rutas.** Todos los `throttle:N,M` numéricos usaban un único contador por
  usuario (por IP para las rutas sin sesión), así que el sondeo de la
  importación (cada 3 s, ~20 al minuto) gastaba el cupo de las rutas de 6 al
  minuto: tras ~18 s de importación, subir un CSV, importar partidas, buscar
  amigos o cambiar la contraseña daban 429. Y seis visitas a un enlace público
  bloqueaban el login de esa IP. Cada ruta lleva ahora su propio prefijo
  (`throttle:6,1,login`, `bgg-poll`, `bgg-csv`...).
- **Corregido: la importación de partidas fallaba en PostgreSQL** (en SQLite
  de los tests, no): más de 7.281 partidas no caben en una sentencia (65.535
  parámetros), una partida repetida entre dos páginas de BGG rompía el
  `ON CONFLICT`, y una fecha vacía o inexistente o una duración mayor que un
  `smallint` tumbaban el lote entero. Ahora se importa en lotes de 1.000, sin
  repetidas, se saltan las fechas que no existen y se acotan las cantidades.
  Lo mismo en lotes para la importación de colección (BGG y CSV).
- **Corregido: una reimportación con un trozo de `/thing` fallido** pisaba con
  `NULL` el peso, la valoración, el ranking, el año y la descripción de los
  juegos de ese trozo, pasaba los cooperativos a competitivos y les quitaba las
  mecánicas, para todos los dueños del catálogo. Ahora, de un juego sin detalle
  solo se actualizan los datos de la colección y lo demás no se toca.
- **La importación ya no se da por fallida en 9 segundos.** El límite de 3
  fallos transitorios contaba sondeos "de varios minutos", pero el sondeo es
  cada 3 s; ahora son 10 seguidos y un "sigo preparándolo" (202) reinicia la
  cuenta. En la web, un 429 o un 502 mientras se sondea ya no borra la
  importación pendiente (solo 403/404), y tras salir de la pantalla no se
  vuelve a armar el temporizador.
- **Las estadísticas de partidas ya no dan 500** con un producto
  `quantity × duration_minutes` mayor que 32.767 (el producto de dos `smallint`
  desborda en PostgreSQL).
- **Validación alineada con las columnas:** `image_url` (255), `bgg_id` y
  `bgg_rank` (`integer`), duraciones (`smallint`) devuelven 422 en vez de 500, y
  `max_players`/`max_playtime_minutes` ya no exigen un mínimo cuando no lo hay.
- **Bloquear un id que no existe** daba 500 (clave foránea) frente a 201 si
  existía, lo que permitía enumerar usuarios; ahora responde igual y no guarda
  nada.
- **Rutas con id no numérico** (`/friends/abc/games`, `/bgg-lookup/games/abc`,
  `/email/verify/abc/..`) dan 404 en vez de un `TypeError` (500 y aviso en
  Sentry).
- **Web:** un fallo de red o un 5xx al pedir `/user` ya no cierra la sesión
  (solo un 401); cerrar sesión sin conexión redirige igualmente al login; el
  toast de "sesión caducada" sale como error y no como éxito; el reenvío del
  email de verificación y el autocompletado de BGG enseñan un mensaje si
  fallan.

### Revisión de noviembre: seguridad y privacidad

- **Corregido: una solicitud de amistad PENDIENTE contaba como amistad.**
  `FriendshipService::areFriends()` dejaba el filtro `status = accepted` solo en
  una de las dos direcciones, así que quien recibía una solicitud podía ver la
  colección, las partidas y las estadísticas de quien la había enviado, sin
  aceptarla. Ahora las dos direcciones van dentro de un único `where` y una
  solicitud pendiente da el mismo 404 que un desconocido.
- **Cambiar el email exige la contraseña actual** (`PUT /api/user` →
  `current_password`; el perfil enseña el campo solo si el email cambia). Con
  solo el token (120 días) bastaba para poner el correo de otra persona y,
  con "olvidé mi contraseña", quedarse con la cuenta.
- **Corregido: el CSV reescribía el catálogo compartido.** Un CSV (datos que
  escribe el usuario) actualizaba nombre, peso, valoración, jugadores... de un
  juego que otros usuarios también tienen, saltándose la regla que ya aplica el
  formulario (`UserGamePolicy::updateGame`). Ahora solo actualiza juegos que
  nadie más tiene; los demás se enlazan sin tocar.
- **`POST /api/reset-password` ya no revela si un email está registrado:** un
  email desconocido y un token inválido dan el mismo mensaje (como ya hacía
  `/forgot-password`).
- **El nombre del solicitante en el email de amistad** ya no puede llevar
  enlaces ni imágenes Markdown (se quitan `[ ] ( ) < >` y las comillas
  invertidas).
- **Corregido: la cuenta siguiente veía el enlace público de la anterior.**
  Cerrar sesión no reiniciaba los stores del enlace público ni del detalle de
  un amigo, ni la importación de BGG pendiente guardada en el navegador; ahora
  sí.

### Lavado de cara: datos de los juegos, partidas, aviso del servidor y tipografía

- **Corregido: rangos "2–2 jugadores" y "30–30 min".** Cuando coincidían los
  dos extremos se repetía el número, y si faltaba uno salía "–5 jugadores".
  Ahora pone "2", "30 min" o "5", con "1 jugador" en singular. Un único
  componente (`GameMeta`) pinta estos datos en la colección, "¿A qué
  jugamos?", la colección de un amigo y el enlace público, como pastillas con
  icono para jugadores y duración y el año al final, más apagado.
- **Partidas agrupadas por mes y con fechas legibles.** Antes era una lista
  numerada con "2026-09-01 · 360 min"; ahora cada mes ("septiembre de 2026")
  lleva sus partidas y su tiempo ("3 partidas · 9 h 30 min", contando las
  repeticiones ×N como el resumen), y cada fila la portada, el día ("mar 1") y
  la duración a la derecha ("6 h", "3 h 30 min"). El último mes no enseña
  totales mientras queden páginas por cargar, porque podría seguir en la
  siguiente.
- **El mes en curso del gráfico de actividad** va rayado y con "en curso",
  para que unos pocos días no parezcan un mes flojo.
- **Aviso de servidor despertando.** Tras un rato sin uso la primera petición
  tarda unos 35 s (medido en la petición de arranque) y la colección solo
  enseñaba esqueletos. Si una petición lleva 5 s sin respuesta y la API no
  había contestado nada en 10 minutos, sale un aviso neutro con un indicador
  de carga, que se quita con la primera respuesta. Una importación lenta con
  la API despierta no lo dispara. Mismo módulo que MIRA (`lib/apiWaking.ts`).
- **Fuentes servidas con la app.** El CSS pedía Inter sin cargarla, así que se
  veía Roboto en Android y Segoe UI en Windows. Ahora van Inter para el texto
  y Bricolage Grotesque para títulos, nombres de juego y la lista de partidas,
  como fuentes variables de Fontsource (la CSP solo admite `font-src 'self'`).
  El navegador solo baja los alfabetos que usa: unos 87 KB en español, una
  vez.

### Seguridad, contraste y base de datos (auditoría del 25-10-2026)

- **CSP y cabeceras del frontend.** El build pone una política de seguridad de
  contenido como `<meta>` (scripts solo propios más el script del tema por
  hash, conexiones solo al API); `web/public/_headers` impide incrustar la app
  en otra web (`X-Frame-Options`, `frame-ancestors`), desactiva cámara,
  micrófono, ubicación y pagos (`Permissions-Policy`) y guarda `/assets/*` un
  año (antes se revalidaban en cada visita). Los e2e, que fallan ante
  cualquier violación del CSP, pasan.
- **Límite general de peticiones:** 300 por minuto y usuario en todo el API
  (antes solo las rutas sensibles tenían límite). Los contadores van en un
  fichero local, no en la base de datos (`CACHE_LIMITER_STORE`), así que no
  añaden consultas a Neon.
- **Índices** para las claves foráneas que PostgreSQL no indexa solo:
  solicitudes de amistad recibidas (se consultan en cada navegación),
  bloqueos, expansiones de un juego, filtros por mecánica y categoría, etc.
  Validado en PostgreSQL local.
- **CORS solo desde el frontend** (`ludodex.pages.dev`, sus vistas previas y
  localhost); antes `*`. `CORS_ALLOWED_ORIGINS` lo cambia sin tocar código.
- **Contraste:** el texto claro sobre el verde principal (botones, chips
  activos, iniciales del avatar, burbuja del scrubber) quedaba en 3,58:1;
  ahora usa un tono más oscuro (5,23:1).
- **`<html lang>` sigue al idioma elegido** (lectores de pantalla y
  traductores).
- **CI:** todas las acciones fijadas por SHA y actualizaciones de seguridad de
  Dependabot activadas.

### Fluidez y usabilidad

- **Transición entre pantallas con la API View Transitions**
  (`lib/viewTransition.ts`): la pantalla que sale se desvanece y la nueva
  entra a la vez, con la cabecera quieta. Sustituye al `<Transition
  mode="out-in">` del `RouterView`, que dejaba un instante en blanco en cada
  cambio. Nunca hay dos vistas montadas a la vez (se anima una captura). Sin
  la API, con movimiento reducido, en la primera carga o si solo cambia la
  query, cambio normal. 4 tests.
- **Zona táctil de 44 px** en los botones de icono de 28 px (ver detalles,
  vista compacta, mostrar filtros, mostrar contraseña), con una capa
  invisible; el aspecto no cambia.
- **Corregido:** el tema claro que sigue al sistema no tenía su color de
  expansión, así que las etiquetas de expansión salían con el violeta del tema
  oscuro.

### Enlace público de la colección

- **Compartir tu colección con quien no tiene cuenta.** Desde Perfil → "Compartir
  mi colección" se crea un enlace de solo lectura (`/c/<token>`) a los juegos que
  tienes: se ve tu nombre, los juegos "lo tengo" (no la lista de deseos, ni tus
  partidas ni tu correo), con buscador, filtro por jugadores y expansiones
  ocultas por defecto. **Caduca a los 7 días** salvo que elijas 30, 90 o nunca; un
  solo enlace por usuario, que se puede regenerar (el anterior deja de valer al
  instante) o dejar de compartir, y la tarjeta muestra la caducidad y las visitas.
- **La tarjeta de Perfil, ordenada tras generar el enlace:** lo principal (el enlace y "Copiar", con su caducidad y visitas) arriba; debajo, separado por una línea, lo secundario (la caducidad y "Generar enlace nuevo", su aviso y "Dejar de compartir"). En móvil, los botones pasan a todo el ancho en vez de quedar sueltos.
- **Seguridad:** token de 256 bits, 404 idéntico para inexistente, mal formado,
  caducado o revocado, `noindex`, `no-store` y 60 peticiones/minuto por IP. La
  ruta pública devuelve solo una lista blanca de campos y hay tests de que no se
  filtra nada. La política de privacidad lo menciona.
- Nueva tabla `share_links` (migración sin datos previos). 22 tests de backend,
  7 de frontend y 2 e2e.
- **Vista previa al pegar el enlace en un chat.** Al compartir `/c/<token>` por
  WhatsApp, Telegram, Discord o similares, la tarjeta muestra "Colección de juegos de
  mesa de <nombre>", cuántos juegos tiene y el icono de LudoDex (en inglés si el
  rastreador lo pide). Antes salía la tarjeta genérica, porque esas apps no ejecutan
  JavaScript y la SPA llega vacía. Lo hace una función de Cloudflare Pages
  (`web/functions/c/[token].ts`) que solo actúa con rastreadores de vistas previas; las
  personas reciben la SPA tal cual, y si la API falla o el enlace caducó cae a la
  página normal sin etiquetas propias. Usa un endpoint nuevo
  (`GET /api/public/collections/{token}/preview`: solo nombre y número de juegos) que
  **no cuenta como visita**, con el mismo 404 uniforme. 2 tests de backend y 11 de
  frontend. La variable opcional `API_URL` de Pages cambia la API consultada (por defecto
  la de producción).

### Correo (API de Gmail): el token ya no caduca cada semana

- **La pantalla de consentimiento de Google pasó de "Prueba" a "En producción".** En
  modo Prueba, Google expira el refresh token a los 7 días y los correos de
  verificación y de recuperación de contraseña dejaban de salir sin avisar hasta
  renovarlo a mano. El token nuevo, emitido después de publicar, no caduca (solo
  deja de valer si se revoca, se cambia la contraseña de Google o pasa medio año sin
  usarse). Funciona en producción.
- **Corrección de la documentación:** el README decía que publicar exigía la
  revisión de seguridad CASA por ser `gmail.send` un scope restringido. Es falso:
  Google lo clasifica como **sensible**, y una app sin verificar puede publicarse
  igualmente (aviso de "app no verificada" una vez al autorizar y tope de 100
  usuarios, que aquí no importa). Lo que sí exige Google es rellenar la información
  de marca con una página principal y una política de privacidad válidas (ver
  sección siguiente).
- **`api/scripts/gmail-refresh-token.ps1`** hace el paso manual de sacar el token: abre
  el navegador en la autorización, recoge el código en un servidor local temporal
  (`127.0.0.1:8085`), lo cambia por el token y lo deja en el portapapeles sin guardarlo
  en ningún fichero. `-NoBrowser` imprime la URL en vez de abrirla y `-Quiet` no
  imprime el token.

### Política de privacidad

- **Página pública `/privacidad`** (español e inglés, enlazada desde el pie):
  qué datos se guardan, para qué, qué servicios de terceros intervienen (Render,
  Neon, Cloudflare, BoardGameGeek, DeepL, Sentry), cómo se usa Gmail (solo
  `gmail.send`, para enviar los correos de verificación y recuperación desde la
  cuenta del servicio, sin leer ni almacenar correo de nadie), cookies y
  almacenamiento, y cómo pedir el borrado de la cuenta o una copia de los datos.
  Google la exige para pasar la pantalla de consentimiento de OAuth de "Prueba"
  a "En producción" y quitar la caducidad semanal del token de Gmail (ver
  `api/README.md`). Prueba e2e nueva: se abre sin sesión y nombra el contacto.

### Pruebas y CI

- **Pruebas de humo de principio a fin con Playwright** (`web/e2e/`): la app real
  contra el API real con una SQLite desechable. Cubren que un juego guardado en
  el API sale en la colección y en el selector, que un token no válido lleva al
  login, que la política de privacidad abre sin sesión, que el enlace público se
  ve sin cuenta y deja de funcionar al revocarlo (también creándolo desde el
  Perfil) y que navegar deja un único `<main>` sin violaciones de CSP: **6
  pruebas**. Nuevo trabajo `e2e` en el CI (informativo de momento, con opcache y
  JIT desactivados en el PHP del API de pruebas, como en el CI de PequeDex) y
  script `npm run e2e`.
- **Trabajo `audit` en el CI:** `npm audit --omit=dev --audit-level=high` sobre
  el frontend. El aviso de `follow-redirects` solo se vio al revisar a mano;
  ahora el CI lo marca en rojo, sin bloquear el despliegue.

### Seguridad (dependencias del frontend)

- **`npm audit` de 8 avisos (1 crítico, 6 altos) a 0, con y sin dependencias de
  desarrollo.** En producción solo había uno: `follow-redirects` 1.16.0 (llega
  por axios y solo se usa en Node) → 1.16.1. El resto eran de desarrollo:
  `shell-quote` (crítico), `brace-expansion` y `postcss-selector-parser`, con
  arreglo por `npm audit fix` (solo cambia el lockfile), y `braces` (4 avisos
  que son 1, sin versión corregida) que se resolvió quitando
  `@vue/eslint-config-typescript`: `eslint.config.ts` usa `typescript-eslint` y
  `vue-eslint-parser` directamente. Verificado: el lint sigue marcando `any` y
  variables sin usar en `.ts` y `.vue`, tipos, 500 tests y build, y un
  `npm ci` limpio sobre el lockfile nuevo funciona.

### Seguridad (endurecimiento de la API)

- **El límite de intentos de login ya cuenta por cliente.** Detrás de Render
  todas las peticiones llegaban con la IP del proxy, así que `throttle:6,1`
  (login, registro, restablecer contraseña, búsqueda de amigos) era un único
  cubo compartido: cualquiera podía bloquear el acceso de todos. Ahora, en
  producción, se usa la IP real que Cloudflare manda en `CF-Connecting-IP`.
- **Cabeceras de seguridad** en todas las respuestas (`nosniff`, sin
  `Referer`, sin marcos, HSTS) y sin `X-Powered-By: PHP/x.y.z`.
- **Los tokens de sesión caducan a los 120 días** (antes no caducaban nunca).
  Pasado ese tiempo la app pide iniciar sesión de nuevo.

### Cambiado (rendimiento)

Medido en producción antes de tocar nada (API despierta, desde el navegador):
`/up` sin base de datos ~140-230 ms, pero `/api/user` ~400-470 ms; cada petición
autenticada hacía 2 lecturas y 1 escritura en la base (Neon, en Londres, con el
API en Fráncfort) antes de empezar; `/api/games` tardaba 1,4-1,7 s y pesaba
660 KB (323 juegos); al abrir la app salían **8 peticiones a la vez** (con
`friends/requests` repetida) y la última acababa a +3,1 s; arranque en frío del
servidor 14,6 s; y la primera consulta tras 5 minutos sin uso (Neon suspendido)
~1,9 s.

- **La app se abre con UNA petición** (`GET /api/bootstrap`) en vez de ocho: el
  usuario, la colección, los catálogos, los amigos, las solicitudes y los
  bloqueos, construidos por los mismos controladores de siempre. Es condicional
  (`ETag`/`If-None-Match`): si nada ha cambiado, `304` sin cuerpo. Los tres
  stores recogen su parte en su `fetchAll()` de siempre y, si la respuesta no
  está (falló, ya se usó o pasaron 30 s), piden lo suyo como antes. El `ETag`
  sale de una sola consulta de agregados y 12 tipos de cambio lo invalidan
  (probados), incluido tocar solo las mecánicas de un juego.
- **Las listas ya no llevan la sinopsis de BGG** (`description`,
  `description_es`): era el 55 % de `GET /api/games` y solo la lee el modal de
  detalle, que la pide al abrirse (`GET /api/games/{game}/description`, con caché
  por sesión). Con 617 juegos locales, la lista pasa de 1175 KB a 467 KB.
- **Sanctum escribía `last_used_at` en cada petición**: ahora, como mucho cada 5
  minutos (`PersonalAccessToken`): una escritura menos por petición.
- **CORS**: `ETag` expuesto (necesario para leerlo desde otro dominio) y
  `max_age` de 0 a 2 h: antes el navegador repetía la petición OPTIONS previa
  antes de **cada** llamada autenticada.
- **No se repite `friends/requests`** al cambiar de ruta justo tras cargarlas.
- **OPcache y configuración cacheada en el contenedor.** El `Dockerfile` no tenía
  OPcache (PHP recompilaba el framework en cada petición) ni se cacheaba la
  configuración, en la CPU mínima del plan Free. Ahora instala la extensión con
  `docker/opcache.ini` y el `entrypoint.sh` ejecuta `optimize` (configuración,
  eventos, rutas y vistas) tras las migraciones (con salida de seguridad si
  fallase). Tras la mudanza a Fráncfort,
  los endpoints triviales seguían en ~280 ms: ese es el suelo que ataca esto.

### Cambiado (base de datos)

- **La base de datos de Neon pasa de Londres a Fráncfort** (2026-10-14), la misma
  región que el API de Render. Neon no permite cambiar la región de un proyecto:
  se creó uno nuevo (Postgres 18, base `neondb`) y los datos se copiaron con
  `backup.yml` + `restore-database.yml` dentro de GitHub, sin que ninguna
  contraseña pasara por un ordenador personal. Recuentos idénticos antes y
  después (1283 juegos, 1391 colecciones, 14 586 partidas, 11 usuarios, 1
  amistad, 176 mecánicas) y 0 avisos de `pg_restore`. Los tokens no se copian a
  propósito: hubo que volver a iniciar sesión. El proyecto antiguo se conserva
  unos días, renombrado, como vuelta atrás.

### Corregido

- **La búsqueda por nombre en "Tus partidas" y en las partidas de un amigo
  distinguía mayúsculas en producción** (`like` en PostgreSQL) pero no en local
  (SQLite): "catan" no encontraba "Catan" solo en producción, y los tests, que
  corren sobre SQLite, no podían verlo. Ahora compara en minúsculas en ambos
  motores. Lo destapó pasar la suite completa del backend sobre un PostgreSQL 18
  local, algo que la CI de LudoDex no hace (306 de 307 pasan; el que queda es el
  test de la carrera por `pair_key`, que solo falla en PostgreSQL por la
  transacción envolvente del propio test, no en producción, donde cada petición
  va sin transacción externa).

### Añadido (copias de seguridad)

- **`backup.yml`**: volcado semanal cifrado de Neon (90 días), que comprueba que
  la copia se restaura y que tiene filas; **`restore-database.yml`**: restaura una
  copia en otra base de datos dentro de GitHub (sirve para mudar de región sin
  manejar contraseñas). Copiados de PequeDex y adaptados a las tablas de
  LudoDex. Antes no había ninguna copia y Neon solo guarda 6 horas de historial.

### Añadido

- **Barrido circular al cambiar de tema** (`ThemeToggle.vue`): en vez de un
  cambio instantáneo, un círculo crece desde el propio botón cubriendo la
  pantalla con el tema nuevo - como un amanecer/atardecer. Usa la View
  Transitions API nativa (Chrome/Edge, Safari 18+) animando el recorte
  circular de la captura del tema nuevo con Web Animations API; en
  navegadores sin soporte, o con `prefers-reduced-motion` activado, cae al
  cambio instantáneo de siempre. El color del halo no está fijado a mano:
  es la propia captura del tema de destino asomando por el círculo, así
  que sale oscuro al pasar a oscuro y claro al pasar a claro sin lógica
  adicional. Mismo patrón que el repo hermano PequeDex.
- **Sonido y vibración al interactuar con la interfaz**, con un
  checkbox propio en "Tu cuenta" junto a `discoverable`/
  `share_activity` (mismo formulario, mismo `PUT /api/user`, columna
  `interaction_feedback_enabled` activada por defecto — no hay
  interruptores independientes en este repo). Nuevo composable
  `useFeedback.ts`: 3 tonos cortos sintetizados con Web Audio (sin
  ningún fichero de audio) + `navigator.vibrate()` con feature-detect,
  calcado del que ya está en producción en PequeDex. Enganchado en la
  directiva `v-press` (ya aplicada a ~24 botones primarios/submit de
  toda la app, así que los cubre sin tocarlos uno a uno) y en el toast
  store (`toast.ts`), junto al gesto visual que ya existía — el dado
  girando en `App.vue` en cada confirmación de éxito. También
  enganchado directamente en `PickerView.vue` (solo-mode, orden,
  mostrar/ocultar filtros — la pantalla más táctil de la app, sin
  ningún `v-press` hasta ahora), los borrados con clic-dos-veces de
  `DashboardView.vue`/`EditGameView.vue`, y la resolución del polling
  de importación por usuario BGG en `ImportBggView.vue` (no pasa por
  ningún click).

- **5 tipos de sonido/vibración más en `useFeedback.ts`** —
  `cancel`/`select`/`nav`/`navBack`/`theme`, trasplantados del mismo
  cambio ya hecho en PequeDex, cada uno con timbre y patrón de
  vibración propios (incluido un `playSweep()` nuevo, de frecuencia
  deslizante, para `cancel`): `select` en `SegmentedControl.vue` (el
  selector de idioma del perfil), `theme` al cambiar de modo claro/
  oscuro, `cancel` en "Cancelar" de vaciar la colección y de
  reimportar partidas (con cuidado de no engancharlo en funciones
  compartidas que también cierran tras un guardado con éxito), y
  `nav`/`navBack` (un arpegio de 3 notas ascendentes/descendentes, no
  un barrido continuo — sonaba a silbido en las primeras pruebas en
  PequeDex) al entrar/salir de Añadir juego, Editar juego y el perfil
  de un amigo — las vistas con ruta propia de este repo, alcanzadas
  desde un enlace y con su propio enlace de vuelta.

- Tercer pase de movimiento, esta vez centrado en tarjetas, enlaces,
  categorías, botones e interfaz — a petición explícita de profundizar
  "extensamente" en el tema tras los dos pases anteriores. Investigado
  primero en un artifact aparte con los tokens/tipografía reales de
  LudoDex antes de tocar componentes:
  - **`GameDetailModal.vue`**: el fondo se desvanece y el panel entra
    con un ligero resorte de escala en vez de aparecer/desaparecer sin
    más — el `<Transition name="modal">` envuelve el `v-if` en cada uno
    de los 4 sitios donde se usa (Dashboard, ficha de amigo, Partidas,
    Selector), no el propio componente.
  - **`ThemeToggle.vue`**: los iconos de sol/luna hacen un cross-fade
    con giro al cambiar de tema en vez de saltar directamente, y el
    botón reacciona a hover/active.
  - **`SegmentedControl.vue`** (usado en Idioma/Language de "Tu
    cuenta"): la opción activa se marca con una "pastilla" que se
    desliza por debajo — medida con `offsetWidth`/`offsetLeft`, no con
    porcentajes CSS, porque el `gap` del contenedor no es una fracción
    simple.
  - **`TagInput.vue`** (categorías/mecánicas al editar un juego): quitar
    una etiqueta se anima con fundido+escala en vez de desaparecer al
    instante, con `TransitionGroup` para el reordenado del resto.
  - **`ScrollToTopButton.vue`**: aparece/desaparece con animación en vez
    de con un salto, y reacciona a hover/active como el resto de
    botones flotantes.
  - **`FriendsView.vue`**: las 4 listas (solicitudes entrantes,
    salientes, amigos, bloqueados) usan `TransitionGroup` — aceptar,
    rechazar o eliminar se siente como quitar una fila, no como un
    refresco completo de la sección. Es justo el punto que se había
    dejado fuera del segundo pase por prudencia (pares de filas sin key
    clara) — aquí cada lista es de un único tipo de fila con key
    propia, así que no aplicaba el mismo riesgo.
  - **Enlaces globales** (`base.css`): el subrayado ahora crece desde
    abajo en hover/focus en vez de aparecer de golpe, con el mismo
    ajuste en el logo de la cabecera (`App.vue`).
  Todo respeta `prefers-reduced-motion`. Hallazgo durante la
  implementación: el auto-wrap de Prettier sobre el `aria-label` largo
  del botón "×" de `TagInput.vue` introducía un espacio de más en el
  texto renderizado (detectado porque rompía un test, no a simple
  vista) — corregido con el formato de whitespace control de Vue
  (dangling bracket) protegido con `<!-- prettier-ignore -->`, ya que
  un `--write` normal lo revertía. Verificado en vivo con una cuenta de
  prueba desechable y con el type-check/ESLint/460 tests completos.

- Segundo pase de movimiento, mismo criterio que el de PequeDex: explorado
  antes en un artefacto con 10 propuestas sobre componentes reales
  (`GameCard.vue`, `ActivityChart.vue`, `stat-tile` de "Tus partidas",
  `DensityToggle.vue`...). El lift al pasar el ratón sobre una portada
  gana su equivalente `:active` (invisible al tacto hasta ahora); el
  tooltip con el número exacto de partidas por mes de `ActivityChart.vue`
  pasa de `:hover`-only a también abrirse al tocar la barra (mismo
  hallazgo que el "Ritmo de hoy" de PequeDex), y sus barras crecen desde
  el suelo en cascada al cargar en vez de aparecer ya dibujadas; el toast
  gana el mismo resorte de entrada que ya tenía el dado del header; el
  icono de `DensityToggle.vue` gira/cruza al alternar en vez de
  sustituirse de golpe; "Partidas jugadas"/"Juegos distintos"/"Tiempo
  total" cuentan hasta el nuevo valor y destellan al cambiar; la
  colección y la lista de partidas ganan entrada/salida con fundido (la
  colección además en cascada, acotada a 14 tarjetas); y cambiar entre
  Colección/¿A qué jugamos?/Partidas/Amigos cruza con un fundido breve
  en vez de cortar de golpe. Hallazgo propio durante la implementación:
  poner `ref` directamente en un `<TransitionGroup>` (para la colección)
  rompía en silencio `useCollectionScrubber` - ese ref pasa a ser la
  instancia del componente, no el `<ul>` real que el scrubber A-Z espera,
  confirmado con una prueba aislada de Vue antes de aplicar el cambio y
  corregido derivando el `<ul>` real desde `.$el`.

- Un pase de interacción/vivacidad tras revisar la web y notar que
  funcionaba bien pero apenas tenía brillo — casi ningún `transition`/
  `animation` en el CSS base. Probado antes de tocar código con un
  demo interactivo aparte (artifact HTML con los tokens reales de
  LudoDex) para validar cada efecto. Seis piezas:
  - **Botones**: se elevan 1px al hover y se comprimen (`scale(0.96)`)
    al pulsar, en vez de solo cambiar de color de golpe.
  - **Cards** (`GameCard.vue`, usado en Colección/Picker/ficha de
    amigo): se despegan (`translateY(-4px)` + sombra más profunda) al
    pasar el ratón — nuevo token `--shadow-card-hover` en ambos temas.
  - **Badges**: pop de entrada (`scale`+`opacity`, `cubic-bezier`
    elástico) la primera vez que se montan — más visible al marcar un
    amigo en "Jugar con" y aparecer su etiqueta de propiedad.
  - **Toasts**: ya tenían una entrada deslizante (`ToastNotification.vue`)
    de una pieza de trabajo anterior — sin cambios aquí.
  - **Skeleton loaders** (`SkeletonGameCard.vue`, nuevo): sustituyen al
    spinner+texto "Cargando tu colección..." en Colección y en la carga
    inicial del Picker — un `role="status"`/`aria-busy` con el texto
    real en un `.sr-only` nuevo mantiene el anuncio para lectores de
    pantalla pese a que el skeleton en sí es puramente visual. La carga
    de la colección de un amigo dentro del Picker (ya con el formulario
    visible) sigue con el spinner de antes — sustituir resultados que
    ya se ven por skeletons ahí habría escondido contenido real.
  - **El dado de marca como confirmación**: el 🎲 del nav gira/rebota
    brevemente cada vez que aparece un toast de éxito (guardar,
    eliminar, bloquear...) en cualquier página - nunca en uno de error.
    Un único punto de integración en `App.vue`, observando el store de
    toasts, en vez de disparar el gesto desde cada acción una por una.
  Todo respeta `prefers-reduced-motion`. Verificado con tests nuevos
  (el gesto del dado, disparado/no disparado según el tipo de toast) y
  en vivo en navegador (skeletons durante la carga real, hover de
  cards/botones).

- Anillo de color al pasar el ratón sobre una tarjeta de juego
  (`GameCard.vue`), distinto según qué es: ámbar si está en "Lo quiero"
  (mismo color que su badge), violeta si es una expansión (mismo color
  que su franja lateral), teal si es un juego base que ya tienes (el
  caso normal — mismo color que el badge "Lo tengo"). Solo Colección
  pasa `is-wishlist`, ya que Picker y la ficha de un amigo nunca listan
  juegos en la wishlist. Un `outline` (no `border`), para no mover el
  layout de la tarjeta al aparecer. Aumentado de 2px a 3px tras
  probarlo.

- Los mismos efectos llegan a "Colección compartida" en la ficha de un
  amigo: el hover con anillo ya llegaba solo (usa el mismo
  `GameCard.vue`), pero la carga inicial seguía con el spinner+texto de
  antes - ahora también muestra la rejilla de `SkeletonGameCard`, igual
  que Colección y el Picker. La pestaña "Partidas" de la ficha (una
  lista, no una rejilla de juegos) sigue con el spinner - no aplica
  aquí.

- **Gráfico de actividad en "Tus partidas"**, maquetado antes en un
  artifact aparte para validarlo. `PlayStatsCalculator` (compartido por
  `PlayController::stats()` y `FriendPlayController::stats()`) añade
  `monthly_activity`: los últimos 12 meses naturales, más antiguo
  primero, con relleno a cero — agregado en PHP a partir de
  `played_at`/`quantity`, no con SQL específico de un motor
  (`DATE_TRUNC`/`strftime`), para funcionar igual en sqlite local y
  Postgres (Neon) en producción. `ActivityChart.vue` (nuevo) dibuja una
  barra por mes con los tokens reales, resalta el mes con más partidas
  y muestra un tooltip al pasar el ratón con el mes y el número exacto
  (vía `Intl.DateTimeFormat`, sin tabla de nombres de mes a mano).
  Aparece en "Tus partidas" y en la pestaña "Partidas" de la ficha de
  un amigo, entre las stat-tiles y la lista.

- Hover en las filas de partidas y en la portada que sirve de enlace,
  en ambas ventanas (`PlaysView.vue` y la pestaña "Partidas" de la
  ficha de un amigo): la fila entera resalta el fondo al pasar el
  ratón, y la portada se escala (`scale(1.08)` + `--shadow-card-hover`)
  igual que las cards de Colección/Picker, pero sin anillo — a 56px un
  outline se veía recargado. De paso, la portada de la pestaña
  "Partidas" de un amigo ahora también abre el modal de detalle al
  pulsarla — antes solo era una imagen sin enlace, a diferencia de
  "Tus partidas", que ya lo tenía. El icono de "Reimportar" se deja tal
  cual, a propósito.

### Corregido

- Guardar un juego editado sin tocar nada devolvía 403 ("No se ha
  podido guardar el juego. Revisa los datos.") en cuanto otra cuenta
  también lo tenía en su colección — reportado en vivo y reproducido
  contra la cuenta real de producción. `UserGameController::update()`
  trataba cualquier reenvío del formulario (siempre manda todos los
  campos, no solo los cambiados) como una edición real del `Game`
  compartido, disparando `UserGamePolicy::updateGame` — correcta para
  un cambio genuino, pero no para un resubmit idéntico. Arreglado
  comparando contra los valores ya guardados antes de decidir si la
  petición toca el juego compartido (mecánicas/categorías incluidas,
  como conjunto sin importar el orden). De paso, un 403 real (edición
  genuina de un juego compartido) ya no muestra el mensaje genérico de
  "revisa los datos" — explica que el juego es compartido y por qué no
  se puede editar.

- El "press" de `.btn:active` (segunda ronda de movimiento) nunca
  llegaba a pintarse en ningún botón de acción real — Guardar,
  Eliminar, Aceptar/Rechazar solicitud, Bloquear, Buscar, Reimportar...
  — señalado directamente tras la tercera ronda. Causa: `:active` no
  puede aplicar a un elemento ya `disabled`, y el propio manejador de
  clic de esos botones pone `disabled` de forma síncrona antes de que
  el navegador llegue a pintar el frame con el clic activo — confirmado
  disparando un `mousedown` real y viendo `btn.matches(':active')`
  devolver `false`. Arreglado con una directiva nueva (`v-press`,
  `directives/press.ts`) que marca el botón con una clase `.is-pressed`
  en `pointerdown` — antes de que Vue tenga ocasión de deshabilitarlo —
  y la retira al soltar o, si el botón ya está deshabilitado para
  entonces, con un timeout de seguridad.

- `SkeletonGameCard.vue` animaba el brillo con `background-position`,
  que fuerza repintado en cada frame — con hasta 8 tarjetas
  parpadeando a la vez durante una carga real, competía de verdad por
  el hilo principal justo cuando el navegador estaba decodificando las
  portadas reales llegando detrás, haciéndolas notablemente más lentas
  en aparecer (encontrado en vivo: la petición a la API ya volvía
  rápido, solo las fotos se quedaban atrás). El brillo pasa a ser una
  capa `::after` aparte animada con `transform: translateX(...)`, que
  el navegador compone sin tocar el hilo principal.

- CI en rojo de forma intermitente desde el 26-29/09 (visto en las dos
  PR de dependabot del finde y en el propio push a `main`, todas con el
  mismo fallo): `PlaysStatsTest > it returns 12 zero-filled months`
  esperaba 12 claves y recibía 11.
  `PlayStatsCalculator::calculate()` construía cada mes con
  `now()->subMonths($monthsAgo)->format('Y-m')` sin anclar antes al
  día 1 — Carbon, al restar meses sobre un día que no existe en el mes
  destino, desborda al mes siguiente en vez de fallar (hoy, día 30,
  restando 7 meses cae en "30 de febrero", inexistente, y Carbon lo
  reinterpreta como el 2 de marzo), así que dos `$monthsAgo` distintos
  acababan formateando el mismo `"Y-m"` y `mapWithKeys()` colapsaba esa
  clave duplicada en una sola. Solo se manifiesta en días concretos del
  mes (29-31, según qué mes caiga 7 meses atrás), lo que explica que
  llevara tiempo sin saltar en local. Arreglado anclando
  `now()->startOfMonth()` antes de restar — el día 1 siempre existe en
  cualquier mes, así que el desbordamiento deja de ser posible.

## [0.12.0] - 2026-09-10

### Añadido

- **Bloqueo de usuario y visibilidad de colección/partidas** — los dos
  puntos que quedaron fuera de alcance a propósito al planificar la
  comparación de colección (issue #21 original, ya desaparecido al
  recrear el repo). Dos piezas independientes:
  - **Bloqueo**: nueva tabla `user_blocks` (unidireccional, separada de
    `friendships` porque puede existir sin que haya habido nunca una
    amistad). Bloquear borra cualquier amistad/solicitud pendiente entre
    ambos y evita que la persona bloqueada vuelva a encontrarte por
    búsqueda o a enviarte una solicitud — en ambos casos con el mismo
    mensaje genérico que ya usa "no descubrible"
    (`FriendshipService::search()`/`sendRequest()`), para no convertir
    el bloqueo en un oráculo de quién te ha bloqueado. Botón "Bloquear"
    en "Tus amigos" y en "Solicitudes recibidas", sección nueva
    "Usuarios bloqueados" con "Desbloquear".
  - **Visibilidad**: un interruptor global nuevo en el perfil,
    `share_activity` (activado por defecto, a diferencia de
    `discoverable` — para no romper de golpe ninguna amistad ya
    aceptada), que controla lo que ve un amigo ya aceptado, no quién
    puede encontrarte. Empezó como dos interruptores separados
    (`share_collection`/`share_plays`) pero se fusionaron en uno solo
    tras revisar que tener 3 controles de visibilidad distintos
    (sumando `discoverable`) era una granularidad excesiva para un
    proyecto de este tamaño. `FriendCollectionController`/
    `FriendPlayController` devuelven `403` (no `404`) cuando el amigo
    lo tiene desactivado — a diferencia del `404` de
    `resolveAcceptedFriend()`, aquí no hay nada que ocultar (el viewer
    ya sabe que sois amigos), así que un código distinto permite que
    `FriendDetailView` muestre el aviso solo en las secciones afectadas.
    De paso corregido un bug real: antes de esta pieza, `friendDetail.ts`
    compartía un único flag `notFound` para cualquier error — reutilizar
    ese mismo flag para "no compartido" habría ocultado la página entera
    por un fallo en una sola sección; ahora `activityHidden` es
    independiente de `notFound`.

  Verificado en vivo en local con las dos cuentas de prueba: tras
  bloquear, la otra cuenta no puede reenviar solicitud y la búsqueda por
  email da "no encontrado"; al desactivar `share_activity`, la otra
  cuenta ve el aviso tanto en Colección como en Partidas. Pint/PHPStan/
  ESLint/vue-tsc limpios (recuento de tests pendiente de la verificación
  final tras la fusión a `share_activity`).

- **Función de amigos**, cerrando el área que el README dejaba fuera de
  alcance a propósito. Planificada y construida en 4 fases
  independientes (la 4ª, bloqueo y visibilidad, es la entrada de arriba
  — las 3 primeras son esta entrada):
  - **Fase 1 — Relación y descubrimiento**: buscar a alguien por email
    (`GET /friends/search`, limitado a 6 peticiones/min para no
    convertirlo en un oráculo de qué emails están registrados), enviar
    solicitud, aceptarla o rechazarla, y ver la lista de amigos
    aceptados junto con las solicitudes pendientes. Un punto en el nav
    de "Amigos" avisa de solicitudes sin leer, además de un email al
    recibir una.
  - **Fase 2 — Colección y partidas compartidas**: la ficha de un amigo
    (`FriendDetailView`) compara ambas colecciones vía
    `GET /friends/{friend}/games` — juegos en común, solo tuyos, solo
    suyos — y muestra su historial de partidas
    (`GET /friends/{friend}/plays` + `/stats`) con el mismo ojo de
    detalles, scrubber A-Z y ranking BGG que "Tu colección".
  - **Fase 3 — "¿A qué jugamos?" en grupo**: nuevo selector "Jugar con"
    en el Picker que, al elegir un amigo, amplía el conjunto jugable a
    la unión de ambas colecciones (basta con que uno de los dos tenga
    el juego — semántica de "quien trae la copia"), reutilizando el
    mismo endpoint de comparación sin tocar el backend. Cada tarjeta
    lleva una etiqueta de a quién pertenece ("Compartido" / "De
    {nombre}") cuando no es solo tuya, para dejar claro quién pondría
    la copia. (Commit `a17ee61` — el título no incluye "Fase 3" a
    diferencia de las Fases 1/2/4, que sí lo hacen en el suyo; queda
    anotado aquí para que no vuelva a parecer que falta al repasar el
    historial.)

  Verificado en vivo en local con dos cuentas de prueba (colecciones
  con juegos exclusivos de cada una y uno compartido): la unión, las
  etiquetas de propiedad y el contador de resultados se actualizan
  correctamente al elegir/quitar un amigo del selector. 246 tests
  backend + 395 tests frontend en verde, Pint/PHPStan/ESLint/vue-tsc
  limpios.

- Verificación de email en `/register` — mismo hallazgo de auditoría de
  seguridad que en MIRA_MarketLens: cualquiera podía registrarse con
  cualquier email, sin comprobar que su dueño lo pidió
  (`MustVerifyEmail` llevaba comentado desde el principio). `register()`
  sigue logueando al usuario al instante igual que siempre (higiene, no
  una puerta de acceso), pero ahora también le manda el email de
  verificación — vía el driver `gmail_api` de arriba, entrega real sin
  necesitar SMTP. Sigue el mismo patrón ya usado para el email de
  restablecer contraseña: `App\Notifications\VerifyEmailNotification`
  extiende la notificación de serie de Laravel y solo sobreescribe
  `buildMailMessage()`, con el copy en `lang/{es,en}/mail.php` (no
  hardcoded) — así sale traducido de verdad según el `Accept-Language`
  de quien se registra, no siempre en un idioma fijo. El enlace usa una
  URL firmada de Laravel apuntando a la propia API
  (`GET /email/verify/{id}/{hash}`, `EmailVerificationController::verify()`)
  — a diferencia del enlace de restablecer contraseña, que apunta al
  frontend, aquí la firma tiene que comprobarse contra la URL exacta que
  se firmó; no usa el middleware `signed` (mostraría la página de error
  por defecto de Laravel) sino que se comprueba a mano para poder
  redirigir siempre a `{frontend}/verify-email?ok=0/1`.
  `POST /email/verification-notification` reenvía el enlace. Sin
  middleware `verified` en ninguna ruta a propósito — igual que en
  MIRA_MarketLens, esto es confirmación de email, no una puerta de
  acceso. Aviso corto en el header con botón "Reenviar" mientras el
  email siga sin confirmar. 18 tests nuevos entre backend y frontend
  (incluye dos tests de branding en español e inglés), 204 tests
  backend + 332 tests frontend en verde, Pint/PHPStan/ESLint/vue-tsc
  limpios. Verificado en vivo end-to-end en local.

- Mailer alternativo `gmail_api` (`App\Mail\Transport\GmailApiTransport`,
  `MAIL_MAILER=gmail_api`) para poder entregar el email de recuperar
  contraseña a cualquier usuario real sin comprar/verificar un dominio
  propio — la limitación real de Resend sin dominio, que hasta ahora solo
  entregaba al dueño de la propia cuenta de Resend. Envía por la API REST
  de Gmail (HTTPS) en vez de SMTP, así no tropieza con el bloqueo de SMTP
  saliente de Render documentado más abajo — y a diferencia de intentar
  enviar "como" una dirección `@gmail.com` por SMTP desde un tercero
  (fracasa la política DMARC estricta de Gmail salvo que el envío pase de
  verdad por los servidores de Google), esta sí es una entrega real de
  Google. Autenticación por OAuth2 (`GMAIL_CLIENT_ID`/`GMAIL_CLIENT_SECRET`/
  `GMAIL_REFRESH_TOKEN`), nunca una contraseña — ver `api/README.md`,
  "Alternativa a Resend sin dominio propio (API de Gmail)", para la
  configuración manual de una sola vez. 4 tests nuevos
  (`GmailApiTransportTest`) con `Http::fake()`, sin llamadas reales a
  Google; 194 tests backend en verde, Pint/PHPStan limpios.

- El email de "restablece tu contraseña" lleva ahora el dado de LudoDex
  (el mismo favicon, 32×32) a la izquierda del nombre de la app en la
  cabecera, en vez del texto plano genérico que dejaba la plantilla de
  Laravel sin tocar — mismo patrón que ya usa MIRA_MarketLens (imagen +
  texto en línea, `class="brand-mark"` en el tema
  `resources/views/vendor/mail/html/themes/default.css`, servida desde
  `public/img/` de esta misma API, no del frontend). Verificado
  renderizando la notificación real en local: el HTML generado trae el
  `<img>` con el tamaño/margen correctos antes del texto.

- Monitorización de errores en producción vía Sentry (plan gratuito,
  `sentry/sentry-laravel`), cableada en `bootstrap/app.php`
  (`Sentry\Laravel\Integration::handles()`) — motivado directamente por lo
  que costó diagnosticar el fallo de SMTP de más abajo: varias rondas de
  pedir al usuario que copiara y pegara a mano la línea de log correcta
  desde el panel de Render. Sin `SENTRY_LARAVEL_DSN` puesta (vacía por
  defecto) el SDK no hace nada, en ningún entorno. `traces_sample_rate` se
  deja sin definir a propósito — solo errores, sin gastar cuota del plan
  gratuito en tracing de rendimiento.

- Los tres formularios que piden un usuario de BGG (las dos pestañas de
  "Importar BGG" y el panel de reimportar de "Tus partidas") se rellenan
  ya con el usuario guardado en el perfil, si lo hay — sigue siendo un
  campo normal, editable y que se puede borrar sin más, no algo bloqueado
  ni sincronizado de vuelta al perfil.

- Cada partida de "Tus partidas" muestra "Expansión de {nombre}" bajo
  el nombre del juego jugado, cuando ese juego es una expansión — texto,
  no una segunda imagen de portada junto a la suya, para no duplicar
  imágenes en una lista que puede llegar a miles de filas.

- **Secciones expandibles en "Colección compartida"** — "En común",
  "Solo tú" y "Solo {amigo}" ganan una cabecera clicable con chevron
  (expandidas por defecto, a diferencia del desglose de "más jugados"
  en Partidas, que sí colapsa por defecto: aquí son el contenido
  principal de la pestaña). `v-show` en vez de `v-if` para ocultar la
  lista al colapsar, no desmontarla — el scrubber A-Z sigue
  encontrando los elementos en el DOM.

  El scrubber A-Z de esta pestaña pasa a indexar solo la sección en la
  que estás — no una única lista alfabética combinada, como hacía antes
  (y como siguen haciendo Colección y "¿A qué jugamos?", que solo tienen
  una lista propia cada una). Al hacer scroll y cruzar la cabecera de
  otra sección, se recalculan las letras disponibles para esa sección
  en concreto; una sección colapsada nunca ofrece letras propias, ni
  siquiera si otra sección expandida en la misma página hace que el
  scrubber esté visible.

  De paso, el umbral mínimo del scrubber (antes >12 elementos, en las
  tres pantallas que lo usan: Colección, "¿A qué jugamos?" y esta) baja
  a cualquier cantidad mayor que cero — probado en vivo con "En común"
  (12 juegos exactos, justo por debajo del umbral antiguo), que nunca
  podía mostrar su propio scrubber pese a ser una sección real y
  completa por sí misma.

  Detección de sección activa con debounce (recalcula solo cuando el
  scroll lleva ~200ms quieto, no en cada evento) — necesario tras un
  primer intento que recalculaba en cada scroll y competía con el
  propio `scrollIntoView` de un salto en marcha, pudiendo hacer
  desaparecer el scrubber justo después de un clic válido. Verificado
  en vivo, letra por letra, con una colección real de 400+ juegos
  repartida en las tres secciones.

- **"Jugar con" admite varios amigos a la vez** en el Picker (`¿A qué
  jugamos?`) — hasta ahora solo se podía elegir uno. El selector pasa de
  un `<select>` a una lista de checkboxes; el pool sigue siendo la
  unión de todas las colecciones seleccionadas (basta con que uno de
  vosotros tenga el juego), reutilizando el mismo endpoint por parejas
  una vez por amigo (en paralelo) en vez de un endpoint nuevo N-ario. La
  etiqueta de propiedad de cada juego lista ahora a todos los que lo
  aportan ("Compartido con Ana y Bea" / "De Ana y Bea", vía
  `Intl.ListFormat`). Si falla la carga de algún amigo pero no de todos,
  se muestra un aviso no bloqueante sin ocultar lo que sí se cargó;
  solo si fallan todos se mantiene el error a página completa. Tu propia
  colección ya no desaparece al seleccionar un amigo — antes de este
  cambio, un `mineOnly` vacío en el fixture de test podía (de forma
  irreal) vaciarla del todo. Verificado en vivo con tres cuentas de
  prueba combinando tres colecciones reales. El número de jugadores se
  ajusta solo a "tú + cada amigo marcado" al (de)seleccionar alguno, en
  vez de quedarse fijo en el valor por defecto. El bloque "Jugar con" se
  oculta al activar el modo solitario y descarta la selección — jugar en
  solitario no tiene sentido con la colección de otro de por medio,
  mismo criterio que ya aplicaba al filtro de Modo. El resumen de
  filtros colapsado ya no repite el número de jugadores cuando coincide
  con el valor automático "tú + amigos" — los nombres ya lo dicen; si se
  escribe a mano un número distinto, sigue apareciendo por ser
  información real.

### Cambiado

- Licencia del proyecto: de MIT a AGPLv3 — para que un tercero que
  ofrezca este código (o una versión modificada) como servicio de red
  también esté obligado a compartir su código fuente, algo que MIT no
  exige.

- El top 3 de más jugados en "Tus partidas" suma las partidas de una
  expansión a las de su juego base en vez de contarlas por separado —
  BGG nunca registra una partida contra el juego base cuando en
  realidad se ha jugado con una expansión suya, así que un juego
  jugado a menudo repartido entre varias expansiones distintas podía
  salir peor rankeado que uno jugado menos veces bajo un único
  `game_id`. Cuando una entrada del top junta más de un juego concreto
  (el base y alguna de sus expansiones), puede pulsarse para desplegar
  el desglose de cuántas partidas aportó cada uno — colapsado por
  defecto, y sin ningún tipo de interacción en las entradas que no
  juntan más de un juego.

- La tira de salto rápido (A-Z/años/ranking) se separa 20px del borde
  derecho de la pantalla en vez de 14px — seguía sin ser suficiente
  margen frente a un gesto de cambio de pestaña que algunos móviles
  reconocen en el borde, que podía dispararse antes de llegar a
  registrar el propio arrastre del tirador.

- **Repaso de estilos en nav/Perfil**, tras revisarlo en vivo en local
  antes de subir la reorganización de Amigos/Importar BGG:
  - El selector de idioma en Perfil, de un único botón que ciclaba entre
    idiomas (sin mostrar cuál estaba activo) a un `SegmentedControl` con
    ambas opciones siempre visibles, mismo patrón ya usado en PequeDex.
  - El aviso de verificación de email ya no aparece en local — las
    cuentas de prueba nunca tienen el email verificado, así que salía
    siempre en desarrollo sin aportar nada. Comprobado contra `MODE`
    (no `DEV`, que Vitest también activa bajo test) para no ocultarlo
    también en los tests que comprueban su presencia.
  - Los breakpoints del nav, reajustados tras probarlos en vivo:
    "Cerrar sesión" pasa a solo icono en 735px (antes 786px, sin
    cambio real de comportamiento — quedó de un ajuste anterior);
    el nombre de la marca se oculta en 650px (antes 702px); el dado y
    el cambio a menú hamburguesa, antes en breakpoints distintos
    (618px y 576px respectivamente) y ahora unificados en un único
    576px→550px, ya que ambos necesitaban prácticamente el mismo
    ancho.

- **Repaso de estilos en Amigos**, en la misma revisión en vivo:
  - Los 3 botones de una solicitud entrante (aceptar/rechazar/bloquear)
    dejaban muy poco margen junto al avatar y el nombre antes de tener
    que envolver a una segunda línea. Pasan a solo icono con
    `aria-label`/`title` traducidos, mismo patrón ya usado por "Cerrar
    sesión" en el nav — pero solo por debajo de 510px; por encima
    vuelven a mostrar el texto completo con el mismo color.
  - Unificados los criterios de color y de icono/texto entre esa fila y
    la de "Tus amigos" (Ver colección/Eliminar/Bloquear), que tenía el
    mismo problema de espacio pero seguía en texto. "Eliminar" (rojo)
    y "Bloquear" (ámbar, nueva clase `.btn-warning`) dejan de compartir
    color — antes ambos eran rojo pese a ser acciones de gravedad
    distinta.
  - "Bloquear" gana la misma confirmación de doble clic que ya tenía
    "Eliminar" — bloquear también borra cualquier amistad/solicitud
    existente (`BlockService::block()`), así que merecía la misma
    salvaguarda contra un clic accidental que no tenía antes.

### Corregido

- Un fallo al enviar el email de verificación (Resend caído, límite de
  cuota, clave en modo sandbox…) dejaba la cuenta creada en la base de
  datos pero devolvía error al cliente, sin forma de saber que el
  registro sí se había completado — encontrado en local con una cuenta
  de prueba real. `sendEmailVerificationNotification()` se captura y
  solo se loggea (`Log::warning`), mismo patrón ya usado en
  `FriendshipService::sendRequest()` para el email de solicitud de
  amistad. Aplicado también al cambio de email desde Perfil.

- El nuevo selector "Jugar con" en el Picker (`¿A qué jugamos?`)
  desajustaba el resto de filtros — se insertó como primer campo del
  formulario sin ningún `order`/ancho propio, en un layout flex
  afinado al detalle por breakpoint (Buscar/Jugadores/Estructura/
  Género/Ordenar por, cada uno con su propio comentario documentando
  a qué anchura real de dispositivo se ajustó). Movido al final del
  formulario, forzado siempre a su propia fila completa
  (`flex-basis: 100%`) con `order: 999` para garantizar que queda
  detrás de cualquier otro campo aunque este tenga su propio `order`
  en algún breakpoint — así el resto del sistema, ya afinado, no
  necesita ningún cambio.

- Hallazgo de una auditoría de seguridad: `POST /forgot-password` devolvía un mensaje
  distinto según si el email existía o no (`Password::INVALID_USER`) o si se había
  pedido hace muy poco (`Password::RESET_THROTTLED`), permitiendo enumerar qué emails
  están registrados probando el endpoint repetidamente. Mismo arreglo ya aplicado en
  MIRA_MarketLens: la respuesta es siempre la misma exista o no la cuenta, sin cambiar
  el comportamiento real (`Password::sendResetLink()` ya no envía nada por su cuenta
  cuando el usuario no existe).
- Hallazgo de una auditoría de seguridad: cualquier usuario con un solo juego en su
  colección podía reescribir los datos del catálogo compartido (`Game` — nombre,
  puntuación, jugadores, mecánicas...) de cualquier juego que también tuviera en su
  colección, sin más comprobación que ser dueño de su propia fila de colección
  (`UserGamePolicy::update()` solo mira eso, pero `UserGameController::update()` la
  reutilizaba para autorizar también la edición del `Game` subyacente, compartido por
  todos). Ahora una nueva comprobación (`UserGamePolicy::updateGame()`) solo permite
  editar los campos del juego en sí mientras nadie más lo tenga todavía en su propia
  colección — en cuanto un segundo usuario añade el mismo juego, esa edición pasa a
  rechazarse con 403 (cambiar solo el `status` personal sigue funcionando siempre).
- Se probó (y se revirtió en el mismo `Unreleased`, sin llegar a una
  versión etiquetada) un ping periódico contra `/up` para evitar que
  Render duerma esta API en el plan Free. El motivo del reverso: las 750
  horas de instancia gratuitas de Render son por *workspace*, no por
  servicio (confirmado en vivo en la propia página de Billing — este
  workspace tiene 4 servicios, incluidos `mira-marketlens-api` y
  PequeDex, compartiendo ese mismo cupo), y Render **suspende todos los
  servicios Free del workspace**, no solo el que se pasa, en cuanto ese
  cupo compartido se agota en el mes (confirmado en la documentación
  oficial de Render). Mantener despiertas dos apps a la vez, 24/7, se
  habría comido casi 1.150h/mes entre las dos - muy por encima de las
  750h totales, con riesgo real de tumbar PequeDex también. Un ping
  acotado a horario activo en una sola app (`mira-marketlens-api`, ver su
  propio CHANGELOG) se queda en su lugar; esta API vuelve a dormir
  normal, con el arranque en frío ocasional aceptado a propósito - ya
  documentado antes en este mismo archivo (ver la entrada de agosto sobre
  por qué no había ping).
- `POST /api/games/backfill-translations` (el catálogo compartido, no
  algo propio de quien llama) aceptaba cualquier cuenta autenticada, no
  solo la propietaria de este despliegue. Ahora exige que el email del
  usuario coincida con `OWNER_EMAIL`, y responde 403 en caso contrario.
- Añadir un juego con un `bgg_id` que ya existía en el catálogo
  compartido (otra cuenta ya lo había añadido antes) reventaba con un
  500 sin manejar, en vez de reutilizar el juego ya existente — `bgg_id`
  es único en `games` desde la primera migración. Ahora reutiliza esa
  fila; si además el usuario actual ya tenía ese juego en su propia
  colección, responde 422 con un mensaje claro en vez de otro 500.
- El mismo problema existía al editar: cambiar el `bgg_id` de un juego
  ya en la colección al de otro juego que ya existiera en el catálogo
  también reventaba con un 500. Ahora responde 422 en vez de dejarlo
  llegar a la base de datos.
- El panel de reimportar partidas ocultaba parte del usuario escrito
  mientras se importaba — el texto del botón cambia de "Importar" a
  "Importando…", más largo, y el input (único elemento flexible de la
  fila) cedía ese espacio extra encogiéndose. Ahora el botón "Cancelar"
  de esa misma fila desaparece mientras se importa (ya es irrelevante
  en ese momento), liberando ese espacio para el input.
- `/api/forgot-password` nunca enviaba el email de verdad en producción —
  `MAIL_MAILER` no estaba configurada, así que caía en `log` (escribe el
  correo en `storage/logs/laravel.log` en vez de enviarlo). Probado en
  vivo que SMTP directo no es viable en Render: mismo timeout de conexión
  contra `smtp.gmail.com` en los puertos 587 y 465, con credenciales
  correctas — la plataforma bloquea SMTP saliente por completo, algo
  habitual para evitar abuso de spam desde cuentas gratuitas.
  `MAIL_MAILER=resend` en su lugar (su SDK ya estaba en `composer.json`,
  sin cambios de código) funciona porque envía por API HTTPS, no SMTP.
  Verificado en producción de extremo a extremo: petición real, entrega
  confirmada en el panel de Resend y en la bandeja de entrada, enlace de
  restablecimiento funcionando. Sin un dominio propio verificado en
  Resend todavía, el remitente sigue siendo `onboarding@resend.dev` y
  solo llega a la cuenta de Resend usada — pendiente para cuando haya un
  dominio propio (ver README de la API).
- En Colección y en "¿A qué jugamos?", el scrubber A-Z (franja flotante
  para saltar de letra) se solapaba en un móvil estrecho con el botón
  "ver detalle" de cada tarjeta — hasta un 45% de su área, lo bastante
  para que un toque ahí a veces empezara a arrastrar el scrubber en vez
  de abrir el detalle (confirmado con `elementFromPoint`/
  `getBoundingClientRect`, no solo a ojo). La causa no era falta de
  z-index en el botón, sino que `.cover-scrim` (GameCard.vue) ya
  establecía su propio contexto de apilamiento — cualquier z-index dado
  al botón quedaba atrapado dentro de él, sin llegar nunca a competir con
  el del scrubber. Subir el z-index de `.cover-scrim` en su lugar
  arreglaba el botón pero rompía el propio scrubber en casi todo su
  recorrido (el cuerpo de cada tarjeta pasaba a ganarle también en las
  zonas sin ningún control interactivo). Arreglo real: quitarle a
  `.cover-scrim` su z-index explícito (ya no hacía falta - el orden del
  DOM ya bastaba para pintarlo sobre la imagen) y dárselo solo al botón,
  liberándolo para competir de verdad con el scrubber sin afectar al
  resto de la tarjeta.

- El enlace "Amigos" del nav no quedaba marcado como activo al estar en
  la ficha de un amigo (colección compartida/partidas) — el resaltado
  automático de `RouterLink` solo compara contra la ruta `friends`
  exacta, no contra `friend-detail`. Ahora también se marca activo ahí.

- El scrubber A-Z de la ficha de un amigo aparecía también en la pestaña
  "Partidas", donde no hay nada que recorrer con él — ahora solo se
  muestra en "Colección compartida". Cambiar de pestaña desmonta las
  secciones de colección (`v-if`), pero `currentSectionKey`/
  `scrubberPool` no se reseteaban solos al no depender de la pestaña
  activa; se resuelve extendiendo el mismo flag `hidden` que ya oculta
  el scrubber con el modal de detalle abierto.

## [0.11.0] - 2026-08-23

### Añadido

- Casilla "Reimportar todo el historial" en "Tus partidas" y en la
  pestaña "Partidas" de "Importar BGG" — una partida rellenada en BGG
  con fecha antigua (backfill de una jugada de hace tiempo) queda fuera
  de la ventana incremental habitual (últimas partidas guardadas menos
  una semana de margen), así que un reimport normal nunca llega a
  pedirla a BGG por mucho que se repita o se espere. Marcando la casilla
  se salta ese filtro y se trae el historial completo, igual que en la
  primera importación.
- Tirador para mover la tira de salto rápido (A-Z/años/ranking) a
  cualquier punto de la pantalla, arrastrando desde el icono de puntos
  en su parte superior — doble toque para volver a la posición por
  defecto. Ordenar por ranking BGG ensancha mucho la tira (tramos como
  "101-500" en vez de una sola letra), y esa versión ancha llegaba a
  tapar por completo el botón de ver detalles de la columna derecha en
  el móvil; perseguir el solape ajustando la tira o el botón cada vez
  que cambia el ancho o el criterio de orden no es viable a largo plazo,
  así que ahora se puede apartar una vez y se queda ahí (guardado en el
  propio dispositivo).

### Cambiado

- El botón de ver detalles de cada juego (icono del ojo, en "Tu
  colección" y en "¿A qué jugamos?") se separa 4px del borde derecho de
  su tarjeta — pegado al borde, en la columna más a la derecha de la
  rejilla quedaba tan cerca de la barra de scroll real del navegador que
  a veces el toque destinado al botón caía sobre ella en su lugar.
- El título de cada tarjeta de juego (nombre del juego, en "Tu
  colección" y en "¿A qué jugamos?") reduce ligeramente su tamaño, de
  1.05rem a 1.03rem.
- El campo de texto de la confirmación de "Vaciar biblioteca" (en Tu
  colección) encoge de forma continua con el ancho de la ventana entre
  404px y 353px, en vez de mantener un ancho fijo y saltar de golpe a
  otro en un único punto — entre esos dos anchos la fila se desbordaba
  y el botón "Vaciar" caía a su propia línea.
- El botón "Vaciar biblioteca" cierra el panel de confirmación si se
  pulsa una segunda vez con el panel ya abierto, en vez de dejarlo
  igual — mismo comportamiento que ya tenía el botón de reimportar
  partidas.

### Corregido

- Una petición sin autenticar que no llevara `Accept: application/json`
  (cualquier cliente HTTP que no lo indique a propósito, como el propio
  `Http::withToken(...)->get(...)` de `translations:sync`) devolvía un
  500 en vez de un 401 — encontrado al depurar un token caducado. Esta
  API no tiene ninguna ruta `login` a la que redirigir, pero el manejo
  por defecto de Laravel para "no autenticado" solo responde en JSON
  cuando ya detecta ese header; si no, intenta redirigir a esa ruta
  inexistente y revienta con `RouteNotFoundException`. Ahora responde
  siempre en JSON con 401, sin depender de qué cabeceras mande el
  cliente.
- El fondo de la página ya no se desplaza mientras el modal de detalles
  de un juego está abierto — al hacer scroll dentro del modal (con la
  rueda o arrastrando en móvil), el gesto llegaba hasta la colección de
  debajo en vez de quedarse solo en el propio modal.

## [0.10.0] - 2026-08-22

### Corregido

- Importar el historial de partidas fallaba por completo ("No se han
  podido importar las partidas.") en cuentas de BGG con un historial
  grande — reproducido directamente con una cuenta real de 7250
  partidas: BGG empieza a devolver 429 (demasiadas peticiones) a partir
  de la página 15 de 73 si se piden todas seguidas sin pausa, y el
  código trataba esa respuesta como un error fatal, descartando también
  las páginas ya descargadas con éxito. Ahora hay una pausa entre página
  y página que se duplica en cuanto una sola página choca con el
  límite (no solo para esa página — para el resto de la importación),
  y un 429 se reintenta con espera creciente antes de rendirse. La
  primera versión de este arreglo (pausa fija de 1s, 3 reintentos)
  bastó para completar la cuenta de 7250 partidas una vez, pero volvió
  a fallar en un segundo intento poco después — el margen de BGG no se
  había recuperado del todo, así que un retroceso fijo no bastaba;
  de ahí que ahora se adapte sobre la marcha en vez de asumir un ritmo
  fijo. Una segunda causa, independiente de BGG, apareció después: con
  cuentas grandes, la propia importación puede tardar varios minutos en
  total (reintentos + pausas), superando el límite por defecto de PHP de
  60 segundos por petición — el log local mostraba el proceso muerto a
  mitad de una espera de reintento, no un fallo real de BGG. Ahora la
  importación levanta ese límite explícitamente por código en vez de
  depender de la configuración de PHP de cada entorno. Verificado en
  producción tras el despliegue: la cuenta de 7250 partidas importa
  correctamente de principio a fin.

### Cambiado

- El ancho máximo de `#app` (1024px) pasa a ser un token compartido
  (`--content-max-width`, en `base.css`) en vez de estar escrito por
  duplicado en `main.css` y en la fórmula de posición de la tira de
  salto rápido — antes, un cambio en uno de los dos sitios no avisaba
  de que había que actualizar el otro a mano.
- Icono de la app (favicon, íconos PWA, apple-touch-icon): pasa del dado
  plano de 5 puntos al mismo emoji 🎲 que ya se usa como enlace a "Inicio"
  en la barra de navegación, sobre el mismo degradado teal — más volumen
  y contraste, y coherente con lo que ya se ve dentro de la propia app.
- El icono de carga (`LoadingSpinner`) pasa del mismo cuadrado plano de 5
  puntos que llevaba el favicon antiguo a un dado isométrico, a juego con
  el nuevo icono de la app — sigue dibujado como vector en `currentColor`,
  así que se adapta igual a claro/oscuro y a cualquier color de texto
  donde se use. También sube de tamaño en los 17 sitios donde aparece —
  con el nuevo diseño, a los tamaños de antes costaba distinguir qué era
  de un simple borrón. Las cuatro escalas ya existentes (14/16/20/28px,
  según el contexto: junto a texto suelto, dentro de un aviso, o como
  estado de carga de página completa) suben en bloque a 22/24/28/36px,
  mismos saltos relativos entre ellas que antes, solo desplazados hacia
  arriba.
- La burbuja que muestra la letra/década/tramo mientras se arrastra la
  tira de salto rápido ahora sigue la altura real del dedo/puntero en
  vez de quedarse siempre a la misma altura fija (el centro de la
  propia tira).
- En "Añadir juego"/"Editar juego" (comparten formulario): desaparece el
  hueco extra bajo "Rellenar desde BGG", y las opciones de "Modo"
  (Cooperativo/Competitivo/Ambos) pasan a estar centradas en vez de
  pegadas al borde izquierdo del recuadro. El mismo formulario gana
  varios puntos de corte responsive nuevos, documentados en detalle en
  `web/README.md`: por debajo de 547px, Jugadores/Duración pasan a
  ocupar toda su fila con Mínimo/Máximo repartiéndose el ancho a partes
  iguales (antes cajas pequeñas y centradas) y las etiquetas escritas
  completas, y Año de juego/Ranking/Valoración/Complejidad hacen lo
  mismo en una rejilla de 2 columnas iguales; por debajo de 428px,
  "Rellenar desde BGG" se abrevia a "Rellenar"; por debajo de 344px,
  "Edad recomendada" se abrevia a "Edad recom.".

### Corregido

- Tres pequeñas inconsistencias visuales en "Partidas"/"Importar BGG",
  encontradas en una auditoría: el botón "Cargar más" llevaba una clase
  `btn-secondary` que no está definida en ningún sitio del proyecto (caía
  en silencio al estilo `.btn` normal); el spinner de carga de "Importar
  BGG" medía 32px en vez de los 28px que usa el mismo tipo de estado en
  el resto de páginas; y el icono del botón de reimportar en "Partidas"
  medía 18px en vez de los 16px de cualquier otro icono-en-botón del
  proyecto.
- Otras tres, misma auditoría: el botón de reimportar en "Partidas"
  tenía `padding: 0.55rem` en vez del token `var(--space-2)` (0.5rem)
  que usa el mismo patrón en "Tu colección"; la miniatura de cada
  partida (`.play-cover`) tenía `border-radius: 5px`, que no coincidía
  con ningún token de la escala (`--radius-sm` son 6px); y "Importar
  BGG" tenía 2rem de margen superior que ninguna otra página con el
  mismo patrón de tarjeta centrada lleva, sin ningún motivo en su propia
  plantilla que lo justificara — quitado.
- La tira de salto rápido (letras/décadas/tramos de ranking) separa
  ahora 14px del borde derecho de la pantalla en vez de 4px, para no
  arriesgarse a chocar con el gesto de "atrás"/"adelante" que algunos
  navegadores/sistemas móviles reconocen justo en ese borde. También se
  ha bajado 40px de su centrado vertical exacto — en "¿A qué jugamos?"
  llegaba a solaparse con el botón de mostrar/ocultar filtros, que flota
  justo debajo del título.
- `POST /register` no tenía límite de peticiones (a diferencia de
  `/login`, `/forgot-password` y `/reset-password`, que sí lo tienen) —
  permitía usarlo como oráculo para averiguar si un email ya está
  registrado sin límite de intentos, y crear cuentas sin límite alguno.
  Ahora lleva el mismo `throttle:6,1` que sus hermanas. `GET
  /bgg-imports/{bggImport}` (el sondeo del estado de una importación en
  curso) tampoco tenía límite, a diferencia de la ruta que la inicia —
  ahora lleva `throttle:30,1`, generoso respecto al sondeo real cada 3s
  del frontend (~20/min) pero sí acota un sondeo descontrolado.
- Importar partidas desde "Importar BGG" refrescaba la lista de
  partidas pero no las estadísticas agregadas — al volver después a
  "Partidas", el total/top 3 se quedaban con los datos de antes de
  importar, ya que esa página solo refresca sus estadísticas si no las
  tenía cargadas ya. Ahora refresca ambas cosas, igual que ya hacía el
  propio botón de reimportar dentro de "Partidas".
- Traducir la descripción de un juego desde "Tu colección" o "¿A qué
  jugamos?" no llegaba nunca al store de Partidas — si después abrías el
  detalle de ese mismo juego desde el historial de partidas, seguía
  mostrando la descripción en inglés pese a que la traducción ya estaba
  guardada en la base de datos. Ahora se actualiza también ahí.
- Dos peticiones concurrentes a la colección o al historial de partidas
  (por ejemplo, una navegación rápida entre páginas antes de que la
  primera petición termine, o un doble clic en "Cargar más") podían
  disparar dos llamadas a la API en paralelo — la segunda ahora se
  ignora mientras la primera sigue en curso.

### Añadido

- Tests para `useCollectionScrubber` (el composable de la tira de salto
  rápido) — no tenía ninguno pese a ser, con diferencia, la pieza de
  lógica más compleja sin cubrir del frontend.
- `php artisan translations:sync` (con `--dry-run`): copia
  `description_es` entre la base de datos local y producción, en ambas
  direcciones, sin sobrescribir nunca una traducción ya existente en
  ninguno de los dos lados. Sustituye al proceso manual de antes (sacar
  el token de sesión de una pestaña ya logueada en producción y llamar
  al endpoint de *backfill* a mano).

## [0.9.0] - 2026-08-22

### Añadido

- Tira lateral de salto rápido en "Tu colección" y en "¿A qué
  jugamos?", al estilo de la lista de contactos de iOS — solo aparece
  con más de 12 juegos visibles, y se adapta al criterio de orden
  activo: con "Nombre" muestra el alfabeto completo; con "Año de
  juego", las décadas realmente presentes en la colección, más un
  hueco final para los juegos sin año conocido (solo si queda alguno);
  con "Ranking BGG", seis tramos fijos ("≤100", "101-500", "501-1k",
  "1k-5k", "5k+", "?") en vez de una casilla por posición exacta, ya
  que el ranking es un rango casi sin límite superior y la mayoría de
  juegos no tienen ninguno. Tocar una letra/década/tramo sin ningún
  juego salta al disponible más cercano en vez de no hacer nada, y
  arrastrar el dedo o el ratón por toda la tira la recorre de un tirón,
  con una burbuja grande mostrando el cajón actual mientras se arrastra.
  En reposo se ve semitransparente y recupera el color sólido al
  acercarse (ratón) o tocar (dedo); en pantallas anchas se ancla junto
  al borde real de la columna de contenido, no de la ventana del
  navegador, y su tamaño encoge de forma fluida en pantallas estrechas.
  Invertir el orden de la lista invierte también la tira, salvo los
  huecos de "sin año"/"sin ranking", que se quedan siempre al final —
  igual que esos juegos se quedan siempre al final de la propia lista,
  en ambos sentidos. Comparte toda su mecánica entre las dos páginas
  mediante un composable (`useCollectionScrubber`).

## [0.8.0] - 2026-08-22

### Añadido

- Bloque de estadísticas en Partidas: partidas jugadas, juegos distintos y
  tiempo total (horas/minutos, o "Sin datos" si ninguna partida tiene
  duración registrada), más un top 3 de juegos más jugados por número de
  partidas (sumando `quantity`, no por número de filas — una entrada de
  BGG con `quantity` 5 pesa más que tres entradas sueltas de otro juego).
  Se calcula en el backend (`GET /api/plays/stats`) sobre todo el
  historial, no solo la página ya cargada, para que el total y el ranking
  sean correctos aunque haya más de una página. Se actualiza también tras
  reimportar.
- El botón de recarga pasa a estar junto al título "Tus partidas", no
  junto al buscador — al añadir el bloque de estadísticas justo debajo
  del título, quedaba demasiado lejos de la vista inicial, y como acción
  de página (no de búsqueda) encaja mejor con el mismo patrón que
  "Vaciar biblioteca" en Colección.
- El contador de la cabecera de "Tu colección" se desglosa en "N base ·
  N expansiones" mientras el filtro de tipo está en "Todos" (en vez de
  un único total), y pasa a decir "N expansiones" o "N juegos base" al
  elegir cada uno de esos dos filtros (en vez de "N juegos" siempre) —
  en todos los casos el contador refleja exactamente lo que hay debajo,
  en vez de un total que solo coincide con "cuántas tarjetas hay
  debajo" en dos de los tres filtros posibles.

### Corregido

- La notificación flotante (guardar/quitar juego, vaciar biblioteca...)
  centraba la caja en pantalla pero no el propio texto — un mensaje que
  ocupaba dos líneas quedaba con la segunda desalineada hacia la
  izquierda en vez de seguir centrada como la primera.
- En "Tu colección", a un ancho de móvil real (~360-389px), el selector
  de tipo ("Todos"/"Juegos base"/"Expansiones") se quedaba sin espacio
  suficiente y recortaba su propia opción más larga a "Expansione" —
  reequilibrado el ancho entre el buscador (más pequeño, pedido
  directamente) y el selector (más grande), de forma que ambos textos
  quepan enteros a la vez.
- **Reportado en real**: cerrar sesión no vaciaba la colección ni el
  historial de partidas ya cargados en memoria — si justo después otra
  persona se registraba o iniciaba sesión en la misma pestaña (sin
  recargar la página), veía brevemente la colección de la cuenta
  anterior hasta que algo forzaba una nueva petición (una recarga
  manual, o importar su propio usuario de BGG). `logout` ahora resetea
  también los stores de `games` y `plays` (`$reset()`), no solo el de
  `auth` — cubre tanto el cierre de sesión manual como el automático
  por token caducado (401), que comparten el mismo método.
- En "Tu colección", entre 741-850px, el grupo de mini-botones (vista,
  vaciar, añadir) no quedaba pegado al borde derecho como debía —
  "Vaciar"/"Añadir" en su formato con etiqueta dejan de usarse en este
  tramo, pero la columna de la rejilla que ocupaban seguía reservando
  su propio hueco (`column-gap`) vacío junto a ella, dejando el grupo
  esos 16px corto del borde real. Colapsada a una sola columna en este
  tramo, ya que ninguno de los dos bloques la necesitaba.
- **Reportado en real**: editar un juego a mitad de un scroll largo de
  "Tu colección" y guardar los cambios devolvía siempre a la parte
  superior de la página en vez de a donde se estaba antes de entrar a
  editar. El router no tenía configurado `scrollBehavior`, y guardar/
  eliminar volvían con `router.push` (una navegación nueva, no un
  "atrás" real) — ahora usan `router.back()`, y el router restaura la
  posición de scroll guardada cuando la navegación es de ese tipo
  (botón atrás real, o `back()`/`forward()`/`go()`), no solo en
  navegaciones hacia una página nueva.

### Cambiado

- El tramo de "Tu colección" que pasa Vaciar/Añadir a solo icono baja de
  880px a 860px y después a 850px (pedido directamente en dos pasos).
- En ese mismo tramo (≤389px), el toggle de vista pasa a alinearse
  abajo, a la altura del texto de recuento, en vez de centrarse en toda
  la altura de la fila del título — a este ancho el título parte en dos
  líneas (título y recuento) y quedaba centrado entre ambas en vez de a
  la altura de la segunda.
- En "¿A qué jugamos?", a un real ~346px, se invierte qué elemento de
  la fila del título baja de línea primero cuando no caben los tres
  (título, contador y botón de vista): antes era el botón el que
  bajaba solo a los 346px, y el contador solo bajaba después, a los
  306px (ambos anchos reportados directamente); ahora el contador es
  el primero en ceder, y el botón (de tamaño fijo) se queda junto al
  título más tiempo — mismo mecanismo que "Tu colección" ya usa en su
  propio tramo estrecho (una rejilla en vez de flex, con el botón en
  una columna aparte alineada abajo), no un intercambio de `order`
  (un primer intento con eso invertía también el orden visual, no solo
  la prioridad de quién cede primero).
- El resumen de filtros colapsado en "¿A qué jugamos?" (el texto con
  los filtros aplicados, p. ej. "2 jugadores") reduce su `padding` de
  1.5rem (heredado de `.card`) a 0.75rem (pedido directamente) — no
  necesita tanto aire como una tarjeta de contenido normal, al ser solo
  una línea de texto.

## [0.7.0] - 2026-08-21

### Añadido

- Página "Partidas": muestra el historial de partidas jugadas, importado
  desde BGG (solo lectura, igual que la colección) — el formulario de
  importación vive como tercera pestaña ("Partidas") dentro de "Importar
  BGG", junto a "Por usuario" y "Desde CSV", en vez de repetirse en la
  propia página de Partidas; su estado vacío enlaza directamente a esa
  pestaña. Por ahora solo guarda juego, fecha, duración y cantidad por
  partida — sin jugadores ni puntuaciones. Si una partida es de un juego
  que aún no está en el catálogo local, se crea automáticamente con sus
  datos de BGG. Pulsar la portada de una partida abre el mismo modal de
  detalle (portada, nombre, descripción, traducción) que el icono del ojo
  en Colección/¿A qué jugamos? — el propio modal se generalizó para
  aceptar un juego "delgado" como el de Partidas (sin mecánicas ni
  categorías) en vez de exigir siempre el objeto `Game` completo, y su
  botón de traducir emite el resultado en vez de depender de que el
  juego esté en la colección cargada para que la traducción persista al
  cerrar y reabrir el modal de esa misma partida. Portadas de la lista
  un poco más grandes (40px → 56px). Cada partida lleva delante un número correlativo
  ascendente que no se reinicia al pulsar "Cargar más". Buscador por
  nombre de juego (con *debounce*, filtrado en el propio backend ya que
  la lista está paginada, a diferencia del filtrado en el cliente de
  Colección/¿A qué jugamos?) para encontrar rápido cuándo se jugó a un
  juego concreto sin recorrer todo el historial. Reimportar partidas ya
  no vuelve a traer el historial completo desde BGG cada vez: se pide
  solo desde la última partida ya guardada (con una semana de margen de
  solapamiento por si se edita algo reciente en BGG); una edición más
  antigua que ese margen sí necesitaría un reimport completo para
  reflejarse. El primer import de un usuario sigue trayendo el
  historial entero, al no haber nada guardado aún que filtrar. Estado de
  carga (icono del dado) mientras se pide la primera página, igual que
  en Colección/¿A qué jugamos? — antes esa espera inicial no mostraba
  ningún indicador. Botón de recarga junto al buscador para reimportar
  sin salir de la página: despliega un panel con el aviso de qué va a
  pasar y un campo para el usuario de BGG, reutilizando el mismo import
  incremental de arriba en vez de duplicar el formulario de "Importar
  BGG" — muestra el mismo spinner de carga mientras la petición está en
  curso.
- Cuarto enlace de nav ("Partidas") junto a los ya existentes, lo que
  obligó a revisar toda la cabecera para anchos estrechos: por debajo de
  576px el nav se sustituye por un menú ☰ desplegable en vez de partir los
  enlaces en dos líneas. Detalle completo de los breakpoints en
  [`web/README.md`](web/README.md#breakpoints-del-header-appvue).
- Revisión completa de los breakpoints del toolbar de "Tu colección"
  (buscador, filtro de tipo, orden, densidad, vaciar/añadir) para anchos
  estrechos, hasta un móvil real de ~360px sin desbordamiento. Detalle en
  [`web/README.md`](web/README.md#breakpoints-del-toolbar-de-colección-dashboardviewvue).
- Revisión completa de los breakpoints del formulario de filtros de "¿A qué
  jugamos?" (Buscar, Jugadores, Estructura, Género, Minutos disponibles,
  Modo, Ordenar por): filas simplificadas y unificadas de escritorio ancho
  hasta un móvil real de ~345px, botón de cambio de vista siempre en la
  barra del título (antes volvía al formulario por debajo de 481px o por
  encima de 1002px), y `row-gap` a 0 en todo el rango en vez de por tramo.
  Detalle en
  [`web/README.md`](web/README.md#breakpoints-del-formulario-de-filtros-de-a-qué-jugamos-pickerviewvue).

### Corregido

- El aviso de partidas importadas usaba siempre el plural en español
  ("1 partidas importadas."), sin distinguir singular — más visible ahora
  que el nuevo botón de recarga muestra ese mismo aviso con más
  frecuencia que el formulario de importación original.

## [0.6.0] - 2026-08-18

### Añadido

- Botón "ver detalles" (icono de ojo) en cada tarjeta, tanto en "Tu
  colección" como en "¿A qué jugamos?", que abre un modal con la
  portada, el título y la descripción del juego (importada de BGG).
  En Colección convive con "Editar"/"Quitar" sin sustituir a ninguno;
  en "¿A qué jugamos?" sustituye al antiguo atajo de edición, que
  encajaba mal en una página pensada para decidir a qué jugar, no
  para gestionar la colección — editar y eliminar quedan así
  centralizados en Colección.
- Traducción al español de la descripción bajo demanda, desde un
  botón "Traducir al español" en ese mismo modal, vía la API gratuita
  de DeepL. Se traduce y se guarda una sola vez por juego (no por
  usuario ni por consulta, ya que el catálogo de juegos es compartido
  entre toda la colección) y sobrevive a vaciar y reimportar la
  biblioteca. Si todavía no hay traducción, si la traducción falla o
  si la app está configurada en inglés, se muestra el texto original
  con una etiqueta "EN" — nunca un error visible.

### Corregido

- La caché de detalles de BGG (24h, por bgg_id) seguía sirviendo, tras
  el despliegue de esta misma versión, respuestas cacheadas de antes
  de que existiera el campo `description` — una reimportación dentro
  de esa ventana de 24h reutilizaba esos datos viejos en vez de
  volver a consultar BGG, así que ningún juego ya cacheado llegaba a
  tener descripción pese a que la funcionalidad estaba desplegada y
  funcionando para cualquier juego nuevo. Clave de caché versionada
  (`bgg:thing:v2:{id}`) para invalidar de golpe lo cacheado con la
  forma antigua.

## [0.5.0] - 2026-08-18

### Añadido

- Botón flotante para volver arriba rápidamente sin hacer scroll,
  en la esquina inferior derecha, visible a partir de cierto
  desplazamiento.
- En "¿A qué jugamos?", el número de jugadores y el modo campaña
  tienen en cuenta ahora las expansiones marcadas como "Lo tengo" del
  juego base (no las que solo están en la lista de deseados), ya que
  BGG publica el rango combinado en la ficha de la propia expansión.
- El panel de filtros de "¿A qué jugamos?" se puede plegar con un
  botón (icono de sliders), dejando solo un resumen de los filtros
  activos — útil para centrarse en los resultados sin desplazarse
  tanto. El botón de cambio de vista (compacta/cómoda) se relocaliza
  junto al título de la sección de forma consistente, en vez de vivir
  embebido en el formulario según el ancho de pantalla.
- Ordenación por nombre o ranking BGG en "¿A qué jugamos?", igual que
  ya tenía "Tu colección" — de paso se reagrupan sus filtros
  (Estructura y Género suben junto a Buscar/Jugadores) para dejar
  hueco al nuevo control.
- Ordenación por año de publicación, en "Tu colección" y "¿A qué
  jugamos?", junto a nombre y ranking. A diferencia del ranking, el
  año no depende de si el juego es una expansión (BGG sí publica año
  para packs y expansiones), así que la opción no se deshabilita según
  el filtro de tipo.
- Icono (un check para "Lo tengo", un corazón para "Lo quiero") junto
  al texto de la insignia de estado en "Tu colección", para
  diferenciarlas más rápido de un vistazo sin depender solo del color.

### Cambiado

- Repaso a fondo del diseño responsive de "Tu colección" y "¿A qué
  jugamos?", contrastado contra móviles reales (hasta 360px) en vez
  de solo simulaciones de ancho — filtros, buscador y tarjetas quedan
  alineados en tablet y en los teléfonos más estrechos en vez de
  desbordar o partirse de forma inconsistente.
- Cabecera: el logo se oculta en pantallas muy estrechas, el nombre de
  usuario se abrevia si hace falta, y el bloque de navegación central
  (Colección / ¿A qué jugamos? / Importar BGG) queda centrado entre el
  logo y los controles de sesión en vez de pegado al logo.
- El enlace "← Volver" en Añadir/Editar juego pasa a estar junto al
  título, a la derecha, en vez de en su propia línea encima — en todas
  las resoluciones.
- Miniatura de portada más grande en el formulario de juego, y mejor
  centrada frente al bloque de nombre + URL de imagen.
- "Importar de BoardGameGeek (opcional)" se acorta a "Importar de BGG
  (opcional)", y la confirmación de "Vaciar biblioteca" pierde la
  aclaración de qué sobrevive al vaciado, dejando solo el aviso que
  importa.
- El texto de confirmación de borrado de un juego ("¿Seguro? Toca de
  nuevo para eliminar") se acorta a solo "¿Seguro?" en pantallas de
  366px o menos, donde era el texto más largo del botón más estrecho
  de la página.
- Se elimina el campo `notes` por juego: estaba completamente montado
  en el backend (columna, modelo, validación) pero nunca llegó a tener
  un campo en el formulario, así que era inalcanzable desde la propia
  app. El objetivo actual sigue siendo importar y organizar la
  colección, no llevar notas — se puede retomar más adelante si hace
  falta de verdad.
- El año de publicación se muestra en la línea de jugadores/duración
  de cada tarjeta, tanto en "Tu colección" como en "¿A qué jugamos?".
- Las expansiones llevan un borde lateral morado en la tarjeta,
  además de la etiqueta de texto "Expansión de..." ya existente — un
  color que no usa ningún otro estado de la app (tener/querer/
  eliminar), para diferenciarlas de un vistazo en colecciones largas.
  Los juegos base se quedan sin marcar a propósito: con solo dos
  estados posibles, marcar la excepción ya basta, y marcar ambos solo
  añadiría ruido visual sin aportar información nueva.
- La etiqueta "Sin ranking en BGG"/"#N en BGG" deja de mostrarse en
  las expansiones: ninguna tiene ranking propio en BGG (el ranking es
  un dato del juego base), así que siempre decía lo mismo sin aportar
  nada. El criterio de ordenación por ranking se deshabilita (sin
  desaparecer del selector) mientras el filtro de tipo está en "Solo
  expansiones", y vuelve a "Nombre" si estaba seleccionado justo
  cuando se cambia a ese filtro.
- Las etiquetas "Expansión de [nombre]" muy largas se truncan con
  puntos suspensivos en vez de cortarse a mitad de palabra contra el
  borde de la tarjeta; el nombre completo queda disponible al pasar
  el ratón por encima.
- Las etiquetas del botón que invierte el criterio de ordenación se
  acortan ("1 → N"/"N → 1" para ranking, ▲/▼ para año) para no romper
  el ancho ya ajustado de los controles de "Tu colección" y "¿A qué
  jugamos?"; el selector de criterio se ensancha en resoluciones de
  escritorio para que "Ranking BGG" se lea completo en vez de
  cortado, sin tocar ninguno de los ajustes ya hechos para móvil/
  tablet.
- Las imágenes de portada de cada tarjeta se cargan de forma diferida
  (`loading="lazy"`) en vez de todas de golpe al abrir la colección.
- La contraseña mínima baja de 8 a 6 caracteres, tanto al crear cuenta
  como al cambiarla.
- El borde lateral de las expansiones usa el mismo morado que su
  etiqueta de texto "Expansión de...", en vez de un tono distinto.
- El selector de tipo (Todos/Solo juegos base/Solo expansiones) se
  ensancha en resoluciones de escritorio, igual que ya se hizo con el
  de ordenar.
- Repaso del ancho de tablet (768-1023px) en "¿A qué jugamos?":
  Minutos disponibles y Modo comparten fila con Ordenar por al final
  en vez de ir cada uno por su lado, y el nombre de usuario se oculta
  en la cabecera hasta 800px de ancho (no solo en móvil) para que los
  enlaces de navegación centrales no partan su texto por falta de
  espacio.
- El README aclara que la relación con BGG es de solo lectura: nada
  de lo que se edita en la app se envía de vuelta a BGG.

### Corregido

- Una expansión con más de un juego base candidato en BGG (p. ej. una
  reimplementación empaquetada junto al original) podía quedar sin
  vincular si el candidato válido no era el último que BGG reportaba,
  mostrándose como juego base en vez de como expansión.
- Iniciar una importación de BGG que fallara por un corte de red — el
  móvil se bloquea justo al pulsar "Importar", por ejemplo — obligaba
  a empezar de cero aunque la petición hubiera llegado al servidor; el
  arranque ahora se reintenta de forma segura (reutilizando la
  importación ya en marcha), no solo el sondeo posterior como antes.
- El nombre y avatar del usuario en la cabecera se quedaban en blanco
  al recargar en cualquier página que no fuera la colección.
- Importar desde BGG podía tardar minutos en vez de segundos para una
  colección ya importada antes. La caché de respuestas de `/thing`
  (añadida en la 0.4.0) consultaba la base de datos una vez por cada
  juego para saber qué estaba ya cacheado, en vez de una sola vez para
  todos — con `CACHE_STORE=database` en producción, una colección de
  ~100 juegos suponía otras tantas idas y vueltas a la base de datos
  solo para esa comprobación. Ahora se consulta y se guarda en bloque
  (`Cache::many()`/`Cache::putMany()`), no una vez por juego.
- El mismo problema reaparecía un paso más abajo: resolver las
  mecánicas/categorías de cada juego durante la importación hacía una
  consulta individual por nombre. Ahora se resuelven y crean en
  bloque.
- Las llamadas a BoardGameGeek no tenían límite de tiempo ni dejaban
  ningún registro cuando fallaban — un fallo de conexión real daba un
  error genérico del servidor en vez del mensaje ya preparado para
  ello, y podía dejar colgada la petición indefinidamente. Ahora
  tienen timeout y quedan registradas.
- La sesión caducada solo se detectaba una vez, al cargar la app —
  si el token expiraba a mitad de sesión, cada acción posterior fallaba
  con un error genérico sin indicar que había que volver a iniciar
  sesión. Ahora cualquier petición con sesión caducada cierra la
  sesión y redirige a inicio de sesión con un aviso.
- Quitar un juego o vaciar la biblioteca fallaba en silencio si la
  petición fallaba, sin ningún aviso visible.
- El temporizador de "confirmar borrado" (tanto en la colección como
  en la ficha de edición) no se limpiaba al salir de la página antes
  de que cumpliera sus 4 segundos.
- Cerrar la pestaña o recargarla con cambios sin guardar en el
  formulario de añadir/editar juego no avisaba de nada, a diferencia
  de la importación de BGG, que sí lo hacía.
- La importación de BGG seguía tardando minutos en vez de segundos
  incluso con la caché de arriba funcionando bien (confirmado con
  datos reales: `/collection` 2,44s, detalles de `/thing` 0,38s). El
  cuello de botella real era la escritura en base de datos — un
  `updateOrCreate` por juego (más las consultas de mecánicas/
  categorías y de la colección del usuario) suponía miles de idas y
  vueltas individuales a Neon para una colección de ~500 juegos, 133
  de los ~137 segundos totales. Ahora se hace en bloque (un upsert
  para los juegos, uno para las mecánicas/categorías de todos los
  juegos a la vez, uno para el estado tengo/quiero de toda la
  colección) — de ~2 minutos a 4-5 segundos en una importación real
  de 493 juegos.
- Una colección real de BGG puede listar el mismo juego dos veces
  (una fila tuyo, otra en deseados, por ejemplo) — el nuevo upsert en
  bloque de arriba no lo toleraba (Postgres: "ON CONFLICT DO UPDATE
  command cannot affect row a second time") y la importación fallaba
  al iniciarse. Ahora se elimina el duplicado antes de escribir nada,
  quedándose con "lo tengo" si las dos filas no coinciden.
- En "¿A qué jugamos?", a 360-366px reales, "Hasta 2h" se quedaba
  solo en una tercera línea en vez de compartir la segunda con "Hasta
  1h"/"Hasta 1h30", y las opciones de Modo (Cualquiera/Cooperativo/
  Competitivo) partían a dos líneas en vez de caber en una — ambos
  casos por márgenes calculados sobre un ancho de tarjeta que nunca
  fue el real. El de Modo necesitó un segundo ajuste tras confirmarse
  en un móvil real que el primer margen (un par de píxeles) seguía
  sin ser suficiente.
- En el formulario de añadir/editar juego, a 360-366px reales, Edad
  recomendada y Estructura se apilaban en líneas separadas en vez de
  compartir fila, y las etiquetas de Ranking en BGG/Valoración/
  Complejidad se partían en dos líneas por un margen demasiado
  ajustado sobre su propio ancho de columna.
- En "¿A qué jugamos?", el bloque de filtros se mostraba de
  inmediato al cargar la página mientras la colección aún se estaba
  descargando, con el filtro de Género apareciendo de golpe (y el
  resto de tarjetas junto a él) justo cuando terminaba la carga. Los
  filtros ahora se ocultan hasta que la colección está lista, igual
  que ya hacía "Tu colección" con su propia barra de herramientas.
- El mismo problema de consulta individual a caché reaparecía, a
  menor escala, en la importación por CSV: buscar el nombre del
  juego base para el aviso de una expansión sin vincular (cuando ese
  juego base no está en el propio CSV) se hacía una vez por
  expansión. Ahora se hace en una sola consulta en bloque para todo
  el archivo.
- Tarjetas con distinto número de etiquetas o líneas de texto dejaban
  una franja en blanco por debajo de las más cortas dentro de la
  misma fila de la rejilla — la caja de la portada no heredaba la
  altura que la rejilla ya estira a la fila más alta. Ahora ocupa el
  100% de esa altura, recortando algo más la imagen en vez de dejar
  hueco vacío.
- Cuando una expansión lista en BGG más de un juego base que el
  usuario tiene en su colección a la vez (por ejemplo dos ediciones
  distintas del mismo juego), se enlazaba con el primero que BGG
  reportara en su respuesta en vez de con el más relevante — caso
  real: los packs de escenario de "Arkham Horror: El Juego de
  Cartas" quedaban enlazados a una edición recién anunciada (sin
  apenas valoraciones en BGG todavía) en vez de a la Edición
  Revisada, donde de verdad sigue publicándose contenido. Ahora se
  prioriza el candidato poseído con mejor ranking en BGG. De paso,
  una expansión que ya tiene un juego base asignado (por una
  importación anterior o por una corrección manual desde el
  formulario de edición) ya no se recalcula en importaciones
  posteriores, para no deshacer sin avisar una corrección ya hecha.
- Un año de publicación (o número de jugadores/duración) que BGG
  reporta como `0` en vez de omitir el dato se guardaba como un cero
  real en vez de "sin dato" — visible en juegos como "Poker Dice",
  que aparecía como el más antiguo de toda la colección al ordenar
  por año. Se trata igual que ya se hacía con el ranking a `0` del
  CSV.
- El fondo del aviso de éxito (verde) apenas se distinguía por ser
  semitransparente; ahora es un verde sólido.

## [0.4.0] - 2026-08-14

### Añadido

- Buscador por nombre en "¿A qué jugamos?", junto al resto de filtros
  (jugadores, duración, modo, género) — con una colección de cientos
  de juegos, incluso tras aplicar esos filtros puede quedar una lista
  larga que recorrer. Funciona igual que el de "Tu colección": filtra
  al momento sobre la lista ya cargada, combinándose con el resto de
  filtros activos en vez de sustituirlos.
- Filtro por tipo de juego (solo juegos base / solo expansiones) en
  "Tu colección", combinable con el buscador y el resto de filtros
  existentes.
- Confirmación de doble toque antes de eliminar un juego ("¿Seguro?
  Toca de nuevo") tanto en la ficha de edición como en cada tarjeta de
  "Tu colección" — sustituye al borrado directo de antes, sin revertir
  a un modal aparte. El aviso se desarma solo pasados unos segundos si
  no se confirma.

### Cambiado

- "Rellenar desde BGG" (en el formulario de añadir/editar juego) ya no
  sobrescribe el nombre o la imagen si el campo ya tiene un valor —
  solo rellena lo que esté vacío, con un aviso junto al botón y una
  nota específica por campo cuando se ha mantenido el valor existente
  en vez de traer el de BGG. Evitaba que reimportar/rellenar cambiara
  sin avisar un nombre en español por el nombre canónico (normalmente
  en inglés) que BGG reporta en `/thing`.
- Rediseño de los campos numéricos del formulario (año de juego,
  ranking, valoración, complejidad) para que quepan en una sola fila
  en vez de apilarse; los campos de jugadores y duración pasan a un
  grupo con mínimo/máximo etiquetados ("Min."/"Max.") en vez de solo
  `aria-label`.
- El botón de eliminar juego de cada tarjeta ("Editar"/"Quitar") ahora
  reparte el ancho disponible a partes iguales en vez de usar un ancho
  fijo, para no desbordar en tarjetas estrechas (vista compacta en
  pantallas pequeñas).
- "Vaciar biblioteca" y "Añadir juego" muestran un icono en pantallas
  estrechas en vez del texto completo, para dejar más espacio al resto
  de controles de la barra de búsqueda.
- El filtro "Con modo campaña" de "¿A qué jugamos?" pasa a tener su
  propio grupo con borde, igual que el resto de filtros (Modo, Minutos
  disponibles), en vez de un `<div>` suelto.

### Corregido

- "Rellenar desde BGG" (en el formulario de añadir/editar juego) podía
  dejar la valoración o la complejidad con más decimales de los que
  admite el propio campo (BGG los reporta con 4-5 decimales, p. ej.
  `2.2809`, pero el input solo acepta 2), y el navegador bloqueaba el
  guardado con su propio aviso de formato antes de llegar siquiera al
  backend. Ahora se redondean a 2 decimales al traerlos de BGG, igual
  que ya hacía el importador de CSV — de paso, un valor de `0` (sin
  votos todavía) se trata como "sin dato" en vez de un cero real.
- La miniatura de la portada en el formulario de añadir/editar juego
  quedaba pegada arriba en vez de centrada frente al bloque de nombre
  + URL de la imagen (dos campos apilados, más alto que la propia
  miniatura), por lo que se veía descolgada hacia la parte superior.
- Igual que la anterior, el bloque de estado del importador por
  usuario (spinner/mensaje mientras BGG prepara la exportación) se
  veía pegado a la izquierda en vez de centrado.
- Una importación por nombre de usuario que quedaba en curso (BGG
  puede tardar varios minutos en preparar la exportación) se perdía
  por completo si la pestaña se recargaba o el sistema la suspendía en
  segundo plano (típico al bloquearse el móvil por inactividad): no
  quedaba ningún indicio de que siguiera funcionando en el servidor,
  solo un formulario en blanco. Ahora el id de la importación en curso
  se guarda localmente y se retoma el sondeo automáticamente al volver
  a cargar la página; además, un fallo de red puntual durante el
  sondeo ya no se trataba como un error definitivo (se reintenta en
  vez de quedarse colgado en silencio).
- En el mismo sentido, el propio backend daba por fallida una
  importación tras un único fallo puntual al conectar con BGG, sin
  posibilidad de recuperarse aunque el siguiente sondeo sí hubiera
  tenido éxito. Ahora un fallo de conexión transitorio (a diferencia de
  un usuario de BGG inexistente, que sigue fallando al momento) cuenta
  como intento fallido sin cambiar el estado, y solo se marca como
  fallida tras varios fallos consecutivos.

## [0.3.0] - 2026-08-13

### Añadido

- Año de publicación, edad recomendada, ranking y valoración de BGG como
  nuevos campos del juego, editables desde el formulario de
  creación/edición y rellenados automáticamente al importar el CSV de
  BGG (columnas `yearpublished`, `bggrecagerange`, `rank` y `average`
  respectivamente). La edad recomendada se guarda tal cual la reporta
  BGG (`"10+"`, `"4-12"`...) en vez de intentar reducirla a un único
  número, ya que el formato no siempre es un rango limpio; se muestra
  seguida de la palabra "años", igual que en la propia BGG. Para la
  valoración se usa el campo `average` de BGG (la media simple de las
  puntuaciones) y no `bayesaverage` ("Geek Rating", el valor ajustado
  con el que BGG calcula su propio ranking): puede salir más alto en
  juegos con pocos votos, pero es el número que BGG muestra de forma
  más visible. Un ranking a `0` en el CSV de BGG significa "todavía sin
  suficientes votos para tener puesto", no "desconocido" — se guarda
  como ranking vacío y las tarjetas de la colección y del selector
  muestran una insignia "Sin ranking en BGG" en vez de un "#0" sin
  sentido. El id de BGG del juego (`objectid` en el CSV), aunque ya se
  usaba internamente para no duplicar juegos al reimportar, nunca se
  guardaba ni se mostraba al crear/editar un juego a mano a pesar de
  tener ahí mismo el botón "Rellenar desde BGG" — ahora el propio campo
  de ese id queda enlazado al juego real.
- Botón "Vaciar biblioteca" en "Tu colección", para reiniciar de golpe
  (p. ej. antes de una reimportación limpia) en vez de quitar juego a
  juego. Solo borra las entradas de colección del usuario (su "Lo
  tengo"/"Lo quiero" y notas); los juegos en sí son un catálogo
  compartido y no se tocan, así que el resto de usuarios y los propios
  datos del juego (mecánicas, ranking de BGG, etc.) no se ven
  afectados. Como no hay soft-delete ni forma de deshacerlo, la
  confirmación no es un simple aviso: hay que escribir el número exacto
  de juegos de la colección para que el botón de confirmar se active.
- Año de publicación, edad recomendada, ranking y valoración también al
  importar por usuario y al usar "Rellenar desde BGG" en el formulario
  manual, no solo al importar desde CSV: la API de BGG ya devuelve estos
  cuatro datos en la misma llamada a `/thing` que ambas rutas hacían de
  antes para mecánicas/categorías/complejidad, así que rellenarlos no
  necesita ninguna petición nueva a BGG, solo parsear más del XML que ya
  llegaba. La edad recomendada no viene tal cual en el XML (a diferencia
  del CSV, que ya trae `"10+"` hecho) — se construye añadiendo un "+" al
  valor numérico de BGG (`minage`), igual que la propia web de BGG lo
  muestra ("Ages: 8+"). Un ranking reportado como el texto literal
  "Not Ranked" (habitual en expansiones) se guarda igual que el `0` del
  CSV: como ranking vacío, no como un valor real.
- Aprobada la solicitud de aplicación a la API de BGG — verificado de
  punta a punta contra una colección real (493 juegos) usando ya el
  token, completando así el hito 3 (antes solo probado con
  `Http::fake()`).
- Selector "Ordenar por" en "Tu colección" (Nombre / Ranking BGG),
  junto al botón que ya invertía el orden A-Z ↔ Z-A — ahora ese mismo
  botón invierte también mejor-ranking-primero ↔ peor-ranking-primero
  cuando el criterio es el ranking. Los juegos sin ranking (no
  vinculados a BGG, o con muy pocos votos para tener puesto) se quedan
  siempre al final de la lista en ambos sentidos, en vez de intercalarse
  como si un "sin ranking" fuera mejor o peor que cualquier número real.
- Traducción al castellano de las categorías de BGG en el selector
  "Género" de "¿A qué jugamos?" (p. ej. "Card Game" → "Juego de
  cartas"). BGG solo las da en inglés, sea cual sea el idioma de la
  app, así que la traducción es solo de cara al usuario: el valor real
  usado para filtrar sigue siendo el nombre en inglés de BGG, y el
  desplegable se ordena alfabéticamente por la etiqueta ya traducida,
  no por el inglés. Una categoría que no esté en la tabla (por ejemplo,
  una escrita a mano en el catálogo) se muestra tal cual en vez de
  desaparecer.
- Esa misma traducción, ahora también en las sugerencias de "Mecánicas"
  y "Género" (antes "Categorías", unificado con el nombre que ya usaba
  el selector del buscador) del formulario de alta/edición — tanto en
  la lista desplegable como en las etiquetas ya añadidas a un juego.
  Se puede buscar escribiendo en español o en inglés indistintamente
  (p. ej. "trabajad" encuentra "Worker Placement" vía su traducción
  "Colocación de trabajadores"). El texto libre para añadir mecánicas o
  géneros que no existan todavía sigue funcionando igual que antes, sin
  restringir a la lista.
- Vínculo visual entre un juego base y sus expansiones, tanto en "Tu
  colección" como en "¿A qué jugamos?": la tarjeta del juego base
  muestra una insignia "+N expansiones" contando cuántas de sus
  expansiones están en la colección (tenidas o deseadas, sin
  distinción), y la tarjeta de cada expansión muestra "Expansión de
  [nombre]" en vez del contador. En el selector de "¿A qué jugamos?"
  las expansiones ya no aparecían como resultado jugable por sí solas
  (no tiene sentido elegirlas sueltas), pero ahora esa ausencia queda
  explicada por el contador en la tarjeta del juego base en vez de ser
  simplemente invisible. El nombre del juego base se resuelve en el
  backend a partir de `base_game_id` para que se vea aunque ese juego
  base no esté en la propia colección del usuario.
- Logotipo "Powered by BGG" (exigido por los términos de uso de la API de
  BGG para cualquier aplicación pública) en el pie de página, visible en
  toda la app y enlazando a boardgamegeek.com. Usa la versión clara u
  oscura del propio logo oficial de BGG según el tema activo de LudoDex.
- Caché de 24 horas (configurable) para las respuestas de BGG sobre un
  mismo juego (mecánicas, categorías, año, edad, ranking, valoración...),
  tanto en la importación por usuario/CSV como en "Rellenar desde BGG".
  Antes cada importación repetía la consulta a BGG para juegos ya
  consultados recientemente (habitual entre distintos usuarios con
  juegos populares en común, o al reimportar la propia colección) - BGG
  pide explícitamente cachear resultados en vez de repetir peticiones
  innecesarias.
- La importación por CSV ya no se salta las expansiones: si hay un token
  de BGG configurado, se importan igual que cualquier otro juego y se
  intentan enlazar con su juego base consultando BGG (misma llamada
  agrupada de 20 en 20 que ya usaba la importación por usuario - probado
  en vivo con un archivo real de 281 juegos, sin problemas de lentitud).
  Cuando el juego base no está en ese mismo archivo, la expansión se
  importa igualmente pero sin enlazar, y se añade un aviso indicándolo
  en el resultado de la importación. Sin token configurado, el
  comportamiento no cambia: se siguen omitiendo por completo, como
  hasta ahora.
- El mensaje final de la importación por CSV ya no menciona expansiones
  omitidas cuando no se ha omitido ninguna (antes decía siempre "(0
  expansiones omitidas por ahora)").
- Selector "Es una expansión de" en el formulario de añadir/editar juego,
  para marcar a mano que un juego es una expansión y de cuál — hasta
  ahora era un dato que solo rellenaban las importaciones de BGG, sin
  ninguna forma de corregirlo o completarlo manualmente. Ofrece los
  juegos de tu propia colección (no todavía el catálogo completo
  compartido entre usuarios), y no permite elegir el propio juego como
  su base.
- El aviso de una expansión importada por CSV que no se ha podido
  enlazar ahora nombra el juego base cuando lo tenemos en caché de una
  consulta anterior a BGG (de cualquier importación o "Rellenar desde
  BGG"), en vez del mensaje genérico de siempre.
- Al escribir a mano una mecánica o género en el formulario de
  añadir/editar juego, si el texto coincide con la traducción al
  español de un término conocido de BGG (p. ej. escribir "Colocación
  de trabajadores"), se guarda directamente como el término original en
  inglés ("Worker Placement"), el mismo que usan las importaciones de
  BGG — así ambas fuentes convergen en la misma etiqueta en vez de
  quedar como dos etiquetas distintas para lo mismo. Solo afecta a los
  términos que ya conocíamos por las tablas de traducción; cualquier
  otro texto se guarda tal cual, como hasta ahora.
- Indicador de carga (el dado girando) durante una importación por
  CSV, igual que ya tenía la importación por usuario — antes solo se
  veía el aviso de texto "no cierres esta pestaña", sin ninguna
  animación mientras se esperaba.

### Corregido

- El título (y el resto del texto) de cada tarjeta de juego podía quedar
  difícil de leer según qué zona de la imagen del juego cayera detrás
  — en casos como "5 More Minutes" el título de la app llegaba a
  solaparse casi por completo con el propio logo de la caja. El
  degradado oscuro ya no se desvanece del todo en la parte alta de la
  tarjeta, y el texto lleva ahora su propia sombra, así que se lee bien
  independientemente de la imagen de fondo. De paso, las tarjetas son
  algo menos altas — antes dejaban una franja de imagen sin ningún
  texto encima, más grande de lo que hacía falta.
- La imagen de cada tarjeta se recortaba centrada verticalmente, lo
  que a menudo dejaba fuera la parte superior de la portada — la zona
  donde suele estar el título o logo del propio juego. Ahora el
  recorte favorece la parte de arriba (sin llegar a pegarse del todo,
  para no perder según qué portadas cuyo logo está más centrado). Se
  probó también un borde blanco a los lados a modo de marco, pero
  quedaba demasiado marcado sobre el tema oscuro y se descartó.
- Reimportar una colección por usuario de BGG ya no borra las mecánicas
  o géneros que hubieras añadido a mano y que BGG no tenga en su propia
  lista para ese juego — antes se reemplazaba la lista entera con la de
  BGG en cada importación, perdiendo silenciosamente cualquier etiqueta
  propia. Ahora se añaden las de BGG sin quitar las que ya hubiera. La
  contrapartida: si BGG deja de reportar una mecánica/género para un
  juego más adelante, esa etiqueta ya no desaparece sola — habría que
  quitarla a mano.
- El selector "Es una expansión de" ofrecía toda la colección, incluidas
  otras expansiones — elegir una de ellas como base habría creado una
  cadena de dos niveles sin sentido (una expansión de otra expansión).
  Ahora solo aparecen los juegos que son de verdad un juego base.

- El importador del CSV de BGG leía las columnas `minplaytime` y
  `maxplaytime` del fichero pero nunca las guardaba, así que la duración
  de cada juego quedaba vacía tras importar por CSV (a diferencia de la
  importación por usuario vía API, que sí la traía) y el filtro de
  duración de "¿A qué jugamos?" no tenía nada con lo que comparar.
- El número de jugadores (mínimo/máximo) al importar el CSV de BGG se
  sacaba únicamente interpretando el "comentario privado" de cada fila
  (p. ej. "Cooperativo - 1/4"), una convención puramente personal del
  propio autor de la app para anotar su colección, no algo que traiga
  ninguna exportación de BGG en general. Cualquier fila sin ese
  formato exacto se importaba sin jugadores en absoluto. Ahora el
  número de jugadores se lee directamente de las columnas propias de
  BGG `minplayers`/`maxplayers`; el comentario privado se sigue usando,
  pero solo como fuente opcional del modo cooperativo/competitivo
  cuando contiene esas palabras, sin generar ya ningún aviso si no las
  reconoce.
- El botón "Buscar" de "¿A qué jugamos?" no hacía nada: los filtros ya
  se aplican al momento sobre un valor reactivo en cuanto se cambian
  (jugadores, duración, modo, categoría...), así que pulsarlo no
  cambiaba el resultado en absoluto. Se retira; el formulario conserva
  el `@submit.prevent` solo para evitar que Intro en el campo de
  jugadores recargue la página.
- Los botones "Editar"/"Quitar" de cada tarjeta en "Tu colección" se
  cortaban en la vista compacta (el ancho de tarjeta más estrecho no
  dejaba sitio para los dos uno junto al otro con su padding habitual,
  y el propio recorte de la tarjeta ocultaba el sobrante en vez de
  dejarlo desbordar). Ahora usan un padding y tamaño de letra más
  pequeños solo en modo compacto; en modo cómodo y escritorio quedan
  igual que antes. Detectado con una captura de la app en el móvil.

## [0.2.0] - 2026-08-12

### Añadido

- Selector de idioma (español/inglés), visible en la cabecera tanto antes
  de iniciar sesión como después (junto al interruptor de tema), no
  escondido en los ajustes de perfil: alguien que no lea español necesita
  poder cambiarlo antes de poder entender el propio formulario de login.
  El frontend usa `vue-i18n`, con la elección guardada en `localStorage`
  igual que el tema. La API también responde en el idioma elegido: un
  nuevo middleware (`SetLocaleFromHeader`) lee la cabecera
  `Accept-Language` que ahora manda el cliente axios y ajusta el locale de
  Laravel en cada petición, así que los mensajes de validación (email
  duplicado, contraseña incorrecta, etc.) y los errores propios de la
  integración con BGG (token sin configurar, usuario no encontrado…)
  salen en el idioma correcto en vez de siempre en español.
- Botón de editar (icono de tuerca) en cada resultado de "¿A qué jugamos?":
  antes había que volver a "Tu colección" para corregir los datos de un
  juego que aparecía mal filtrado (jugadores, duración, modo…), rompiendo
  el flujo de "elige y juega" que es el propósito de esa página. Lleva
  directamente al formulario de edición de ese juego.
- Enlace "← Volver" en las pantallas de añadir/editar juego. La de editar
  es ahora accesible desde dos sitios (la colección y el atajo del
  selector de arriba), así que "volver" recuerda de cuál de los dos vino
  (vía un parámetro en la URL, no en el historial del navegador, para que
  funcione igual aunque se recargue la página) tanto al pulsar el enlace
  como al guardar los cambios — antes, guardar siempre mandaba a la
  colección aunque se hubiera entrado desde el selector.
- `LoadingSpinner.vue`: un dado (con sus 5 pips) girando sobre sí mismo, en
  vez de solo el texto "Cargando…"/"Cargando tu colección…" que había
  hasta ahora. Sustituye a ese texto suelto en la colección, el selector y
  el formulario de edición; junto al aviso de conexión con BGG en la
  importación; y junto al aviso de "puede tardar unos segundos" (arranque
  en frío de Render) de login, registro, perfil y los formularios de
  alta/edición de juego — este último grupo se quedó sin el dado en el
  primer pase porque solo se tocaron las pantallas de juegos, aunque el
  mismo arranque en frío afecta igual a login/registro/perfil. Respeta
  `prefers-reduced-motion` (sin animación si el sistema pide reducir el
  movimiento).
- El filtro de "Minutos disponibles" en "¿A qué jugamos?" pasa de un campo
  numérico libre a un radio de franjas (Cualquiera / hasta 30 min / 1h /
  1h30 / 2h), igual que ya se hace con "Modo": nadie piensa en minutos
  exactos, y evita abrir el teclado numérico en móvil para un valor suelto.
  El filtro de "Estructura" (Cualquiera/Campaña/Arcade) se simplifica a un
  único checkbox "Solo modo campaña": excluir explícitamente los juegos
  con campaña era un caso mucho más raro que buscarlos, así que la tercera
  opción sobraba.
- Recuperación de contraseña desde la pantalla de inicio de sesión, para
  cuando no se recuerda la contraseña: enlace "¿Olvidaste tu contraseña?"
  bajo el campo de contraseña → formulario para pedir el enlace por email
  → formulario para elegir una nueva contraseña. Usa el sistema de reseteo
  ya incorporado en Laravel (`Password` broker, tabla
  `password_reset_tokens`), con un `AppServiceProvider::boot()` que
  redirige el enlace del email a la SPA (`/reset-password?token=…`) en
  vez de a una vista renderizada por el servidor, ya que la API no tiene
  ninguna. En local, sin mailer configurado, el enlace se escribe en
  `storage/logs/laravel.log` (`MAIL_MAILER=log`); en producción queda
  pendiente configurar `RESEND_API_KEY` y `MAIL_MAILER=resend` en las
  variables de entorno de Render (Resend ya viene soportado de forma
  nativa en Laravel 12, y su plan gratuito — 3000 emails/mes — cubre de
  sobra el volumen de esta app). Probado con un envío real a través de
  Resend antes de darlo por cerrado.
- El email de recuperación de contraseña deja de usar la plantilla
  genérica de Laravel (logo y pie de "Laravel", contenido solo en inglés)
  y pasa a tener marca e idioma propios: cabecera y botón en el teal de
  LudoDex en vez de negro, sin logo de Laravel, asunto/saludo/texto
  traducidos a español e inglés según el idioma de quien lo solicita
  (`App\Notifications\ResetPasswordNotification`, con sus propias claves
  en `lang/{es,en}/mail.php`), y el enlace de la cabecera apunta a la SPA
  en vez de a la URL de la API.
- Botón para mostrar/ocultar la contraseña (icono de ojo) en todos los
  campos de contraseña de la app (login, registro, cambio de contraseña
  en el perfil y elegir contraseña nueva tras un reset): evita el error
  de escribir mal la contraseña sin darse cuenta, sobre todo al repetirla.
  Componente reutilizable `PasswordInput.vue`.
- Página 404 (`NotFoundView.vue`) para cualquier ruta que no exista: antes
  el router no tenía ninguna ruta de repuesto y Vue Router simplemente
  dejaba la pantalla en blanco. El botón de vuelta lleva a la colección
  si hay sesión iniciada, o al login si no.
- `<meta name="description">` en `index.html`, de cara a SEO y a que el
  proyecto se entienda mejor como enlace suelto (portfolio, redes).
- Integración continua con GitHub Actions (`.github/workflows/ci.yml`):
  en cada push/PR a `main` corren, en paralelo, los mismos *quality gates*
  que ya se ejecutaban solo a mano — backend (Pint, Larastan, Pest) y
  frontend (ESLint, Vitest, `vue-tsc`, build) — más el badge de estado en
  el README. Junto con Dependabot (`composer`, `npm` y las propias
  Actions), que abrirá PRs automáticos cuando haya actualizaciones,
  incluidas las de seguridad, en vez de depender de acordarse de auditar
  las dependencias a mano de vez en cuando.
- Importación de la colección desde el CSV que exporta BoardGameGeek
  (pestaña "Desde CSV" en Importar BGG, junto a la ya existente "Por
  usuario"), como alternativa mientras la aprobación de la aplicación en
  BGG para el token de la API XML sigue pendiente: ese fichero es una
  exportación directa de la sesión del propio usuario, así que no depende
  de ningún token. A diferencia de la importación por usuario, procesa el
  fichero entero de forma síncrona (sin estado pendiente/polling) y
  devuelve el resultado directamente. El modo de juego y el número de
  jugadores se leen del comentario privado de cada fila (el usuario anota
  ahí, por ejemplo, "Cooperativo - 1/4" o "Solitario") en vez de las
  columnas oficiales de jugadores mínimos/máximos de BGG, porque reflejan
  mejor cómo se juega realmente cada partida. Las expansiones se omiten
  por ahora (el CSV no tiene el enlace expansión→juego base que sí trae la
  API XML), igual que las filas sin "Lo tengo" ni "Lo quiero" marcado.
- Contador de juegos junto al título en "Tu colección" y en "¿A qué
  jugamos?": con una colección de cientos de juegos, tener claro cuántos
  hay en total (o cuántos cumplen los filtros activos en el selector) sin
  tener que contar tarjetas a ojo. En el selector el número se recalcula
  con cada cambio de filtro, ya que refleja los resultados filtrados, no
  el total de la colección.
- Buscador por nombre en "Tu colección": con cientos de juegos importados
  desde BGG, encontrar uno concreto a base de bajar la página dejó de ser
  práctico. Filtra en el cliente sobre la colección ya cargada (igual que
  los filtros del selector), sin llamada adicional a la API; el contador
  del título pasa a reflejar el resultado filtrado, no el total.
- Botón de densidad ("vista compacta"/"vista cómoda") junto al buscador de
  "Tu colección", persistido en `localStorage` igual que el tema: reduce
  el tamaño de la miniatura, el espaciado de la tarjeta y oculta las
  mecánicas para ver más juegos por pantalla sin necesidad de dos vistas
  (grid/lista) separadas — mismo marcado, solo cambia una clase CSS. El
  mismo botón se añade también al bloque de filtros de "¿A qué jugamos?"
  (ahí oculta el modo/campaña en vez de las mecánicas); la lógica se
  extrajo a un composable (`useCollectionDensity`) y a un componente
  (`DensityToggle`) compartidos por las dos vistas, con la preferencia
  común a ambas.
- Aviso ("toast") de confirmación tras añadir, editar o quitar un juego:
  antes, guardar cambios en el formulario de edición redirigía en
  silencio a la colección sin ninguna señal de que se hubiera guardado
  algo, notorio sobre todo cuando el cambio no era visible a simple vista
  en la tarjeta (p. ej. la complejidad). Un mensaje breve ("Cambios
  guardados.", "Juego añadido.", "Juego quitado de tu colección.")
  aparece abajo y se cierra solo a los 3 segundos. Implementado como un
  store (`toast`) y un componente (`ToastNotification`) montado una vez
  en `App.vue`, para que sobreviva a la navegación entre pantallas —
  reutilizable para futuras confirmaciones sin repetir la lógica.
- Botón para eliminar un juego directamente desde su propia página de
  edición (icono de papelera junto al título "Editar juego"), sin tener
  que volver a la colección para quitarlo desde ahí — útil sobre todo
  entrando desde el atajo de edición del selector, que no tiene ningún
  botón de eliminar. Deliberadamente aparte del botón "Guardar cambios"
  (en vez de justo encima o debajo) para que un editar y un eliminar no
  compitan por el mismo gesto.
- Rediseño de las tarjetas de juego en "Tu colección" y "¿A qué
  jugamos?": la portada pasa a ocupar toda la tarjeta como fondo (con un
  degradado oscuro fijo para que el texto se lea igual sobre cualquier
  imagen, independientemente del tema claro/oscuro), en vez de una
  miniatura pequeña en una esquina sobre fondo blanco. Nuevo componente
  compartido `GameCard` que gestiona la imagen, el degradado y el
  fallback (el dado de siempre, ahora centrado) cuando no hay imagen o
  el enlace de BGG ha dejado de funcionar — sustituye a `GameThumbnail`,
  eliminado por quedar sin uso. Las mecánicas dejan de mostrarse en "Tu
  colección" (quedan solo en el formulario de edición): no aportaban
  nada en un vistazo rápido de cientos de tarjetas y no son un criterio
  para decidir qué hacer con un juego ya guardado, a diferencia de las
  etiquetas de modo/campaña del selector, que sí son un criterio de
  decisión y se mantienen.
- Aviso al cerrar o recargar la pestaña mientras se está importando la
  colección (por usuario o por CSV), con el diálogo nativo del
  navegador y un mensaje en pantalla ("No cierres ni recargues esta
  pestaña..."). Navegar entre secciones de la propia app no interrumpe
  ninguna de las dos importaciones (la petición sigue en curso da igual
  qué vista esté montada, y la del CSV va dentro de una única
  transacción, así que nunca queda a medias); el riesgo real es cerrar
  la pestaña o recargar a mitad de la petición, que sí la corta.
- Botón para ordenar "Tu colección" alfabéticamente (A-Z / Z-A, con un
  clic para invertir el orden), aplicado después del buscador — de
  momento solo por nombre, a la espera de si hace falta otro criterio
  más adelante.

### Corregido

- El desplegable de sugerencias de `TagInput` dejaba sus botones dentro
  del orden de tabulación: al pulsar Tab desde el campo de texto, el foco
  podía aterrizar en un botón que el propio evento `blur` acababa de
  eliminar del DOM (al cerrarse la lista), perdiendo el foco de vuelta a
  la página. Ahora esos botones llevan `tabindex="-1"`; seguir eligiendo
  una sugerencia sin ratón sigue funcionando escribiendo su texto y
  pulsando Intro.
- "Recuperar contraseña" mostraba el error en crudo (p. ej.
  `Error: Request failed with status code 500`) cuando el fallo no era de
  validación, en vez de un mensaje traducido como el resto de la app.
- El campo de complejidad (peso) al editar un juego tenía `step="0.1"`,
  que en un input numérico HTML solo admite un decimal: guardar un valor
  con dos decimales (p. ej. 3.64, el formato habitual del dato de BGG, y
  el mismo que ya guarda el importador CSV) lo rechazaba como inválido
  aunque el backend siempre lo había aceptado sin problema. Ahora el paso
  es `0.01`.

- En "¿A qué jugamos?": el filtro "Solo modo campaña" sonaba ambiguo junto
  al botón "Solo" de jugador único de la misma fila (¿"solo" de "solitario"
  o "solo" de "únicamente"?). Pasa a llamarse "Con modo campaña". El campo
  de "Jugadores" también reduce su ancho: no necesita espacio para más de
  dos dígitos.
- El aviso de arranque en frío junto al dado de carga ("Puede tardar unos
  segundos si el servidor estaba inactivo.") se acorta a "Servidor
  inactivo: puede tardar unos segundos.".
- El mensaje de validación de email duplicado (registro y edición de
  perfil) decía "Ese valor de email ya está en uso.", traducción literal
  del paquete de idioma español de Laravel que suena forzada en
  castellano. Ahora dice "El email ya está en uso.".
- El filtro de "Minutos disponibles" en "¿A qué jugamos?" no excluía nunca
  ningún juego: solo comparaba contra `max_playtime_minutes`, y la mayoría
  de juegos (incluidos varios importados directamente de BGG) solo tienen
  relleno un único valor de duración, no un min/max real, así que ese
  campo quedaba a `null` y la condición no se cumplía jamás. Ahora usa
  cualquiera de los dos valores que exista (prefiriendo el mínimo) como
  referencia. Detectado al probarlo en vivo tras un aviso del usuario.
- El icono del interruptor de tema mostraba el modo actual (luna en modo
  oscuro, sol en modo claro) en vez del modo al que cambiarías al pulsarlo,
  al revés de lo que ya decía su propio `aria-label`/`title` ("cambiar a
  modo claro" se mostraba junto a una luna, no un sol). Detectado al
  probarlo tras el 0.1.0. Ahora el icono coincide con la acción: sol en
  modo oscuro (pulsar para aclarar), luna en modo claro (pulsar para
  oscurecer).
- La insignia de estado ("Lo tengo"/"Lo quiero") en "Tu colección" se
  estiraba al ancho completo de la tarjeta en vez de ajustarse a su
  propio texto, a diferencia de las etiquetas de modo/campaña del
  selector — heredaba el `align-items: stretch` del contenedor en
  columna del degradado, ya que a diferencia de esas otras etiquetas no
  vive dentro de una fila flex propia.
- El botón de editar en cada resultado de "¿A qué jugamos?" usaba el
  icono de ajustes/tuerca en vez de uno de lápiz, sin relación con la
  acción real ("editar este juego", no "abrir ajustes").
- La opción "Ambos" del modo de juego decía "Ambos (p. ej. por
  equipos)"; ahora "Ambos (Por equipos)".

## [0.1.0] - 2026-08-09

### Añadido

- Cimientos del proyecto: repo con `api/` (Laravel 12 + Sanctum) y `web/`
  (Vue 3 + Vite + TypeScript + Pinia + Vue Router), cada uno con su propio
  README.
- Autenticación completa de punta a punta: registro, login, logout y
  restauración de sesión al recargar la página, con token Bearer (Sanctum
  Personal Access Tokens) guardado en `localStorage` — ver la nota de
  arquitectura en el README raíz sobre por qué token en vez de cookie de
  sesión.
- Suite de tests Pest en la API (registro, login, logout, rutas protegidas) y
  Pint + Larastan (nivel 5) en CI local desde el primer commit, para no
  repetir la deuda de tenerlos que añadir a posteriori como en otro proyecto
  del portfolio.
- ESLint + Prettier + Vitest configurados en el frontend desde el scaffolding
  inicial (vía `create-vue`).
- Inventario manual de juegos: modelos `games` (con `base_game_id` para
  expansiones), `mechanics` y `categories` (catálogo compartido, reutilizado
  automáticamente por nombre en vez de duplicarse en cada alta), y
  `user_games` como tabla intermedia con estado (`owned`/`wishlist`) y notas.
  Endpoints `GET/POST /api/games`, `PUT/DELETE /api/games/{userGame}`,
  `GET /api/mechanics`, `GET /api/categories`, con autorización por
  `UserGamePolicy` (nadie puede editar o borrar la entrada de otro usuario).
  Frontend: pantalla de colección con tarjetas por juego, formulario de alta
  con selector de mecánicas/categorías como "tags" con autocompletado y alta
  de nuevas sobre la marcha (`TagInput.vue`), y borrado desde la propia
  tarjeta. Verificado de punta a punta en el navegador: alta con mecánicas y
  categorías nuevas, persistencia tras recargar, y borrado.
- Importación de colección desde BoardGameGeek: `App\Services\Bgg\BggClient`
  (llamadas a `xmlapi2/collection` y `xmlapi2/thing`, parseo con SimpleXML) y
  `BggImportService` (upsert de juegos por `bgg_id`, enlace de expansiones a
  su juego base vía el link `inbound` de BGG, inferencia de
  cooperativo/campaña a partir de mecánicas y categorías). Tabla
  `bgg_imports` para trackear el estado (`pending`/`completed`/`failed`) sin
  worker en background: `GET /api/bgg-imports/{id}` reintenta contra BGG en
  la propia petición mientras siga `pending`, y el frontend hace *polling*
  cada 3s (`ImportBggView.vue`). Tests con `Http::fake()` y XML de ejemplo
  realista (colección + expansión + enlace inbound), sin llamadas reales a
  BGG.
- Selector "¿A qué jugamos?" (`PickerView.vue`): filtra la colección propia
  (solo juegos marcados como "lo tengo", excluyendo expansiones sueltas — no
  son jugables por sí solas) por número de jugadores, minutos disponibles y
  modo (cooperativo/competitivo/campaña). Cálculo 100% en el cliente sobre la
  colección ya cargada, sin endpoint ni petición nueva: con el tamaño de
  colección típico de uso personal no hace falta paginar ni filtrar en el
  servidor, y así los filtros responden al instante mientras se ajustan.
- Sistema de diseño visual: paleta propia (teal + ámbar, con variante clara
  vía `prefers-color-scheme`) en `assets/base.css`/`main.css` sustituyendo la
  paleta de ejemplo del scaffolding de `create-vue`, clases reutilizables
  (`.btn`, `.card`, `.badge`, `.form`, `.alert`) aplicadas a todas las
  vistas para no repetir estilos ad-hoc por pantalla, y una cabecera/nav
  propia en `App.vue`. Verificado en el navegador en desktop y en un
  viewport móvil (simulado con un iframe interno, igual que en
  `CV_Optimizer_AI`, porque el redimensionado real de ventana no funciona en
  este entorno de pruebas): las rejillas de tarjetas y los formularios se
  adaptan a una columna sin desbordamientos.

- Despliegue real en capa gratuita: API en Render (Docker, región Frankfurt)
  con Postgres en Neon (región Londres, conexión directa sin pooler — ver
  "Corregido"), y frontend en Cloudflare Pages (región automática vía su red
  global). `api/Dockerfile` construye con `composer:2` y ejecuta en
  `php:8.3-cli-alpine` con el propio servidor de Laravel (sin nginx/php-fpm,
  un solo proceso por contenedor, igual que en `CV_Optimizer_AI`); el
  entrypoint corre `php artisan migrate --force` antes de servir. Verificado
  de punta a punta contra los servicios reales: registro, login, alta y
  borrado de un juego.
- Editar un juego ya añadido (`EditGameView.vue`, ruta `/games/:id/edit`,
  botón "Editar" en cada tarjeta de la colección): reutiliza el mismo
  formulario que el alta manual (extraído a `components/GameForm.vue`) y
  precarga los datos existentes; guarda con `PUT /api/games/{userGame}`.
- Selector "¿A qué jugamos?": con 1 jugador se ocultan los filtros
  cooperativo/competitivo (no hay con quién cooperar o competir en solitario)
  y se resetean si estaban activos; nuevo filtro "Estructura" (Cualquiera /
  Campaña / Arcade — partida suelta), excluyente, como contrapartida directa
  del modo campaña; botón "Buscar" explícito para enviar el formulario
  (el filtrado ya era reactivo, pero no había ninguna acción visible).
- Aviso de "puede tardar unos segundos" en login, registro y formularios de
  juego (`composables/useSlowRequestHint.ts`) cuando una petición lleva
  varios segundos sin resolver — la API en Render tarda hasta ~50s en
  arrancar tras estar inactiva, y sin ningún indicador esa espera parece un
  fallo. También aviso de "Cargando…" mientras se obtiene la colección por
  primera vez en Colección y en el selector.
- Instalable como PWA ("Añadir a pantalla de inicio"): icono propio (un dado
  en los colores de la marca, generado con GD en vez de depender de un
  editor de imágenes externo — ver `web/public/icons/`), `manifest.webmanifest`
  con los tamaños 192/512 (`any` y `maskable`), meta tags de Apple
  (`apple-mobile-web-app-capable`, `apple-touch-icon`) para el comportamiento
  a pantalla completa en iOS, y un service worker mínimo (`public/sw.js`,
  sin ninguna estrategia de caché — la app no tiene historia offline, solo
  existe porque Chrome en Android exige un *service worker* controlando la
  página para ofrecer el diálogo de instalación).
- Editar los datos personales básicos (nombre y email) y cambiar la
  contraseña desde una nueva pantalla "Mi perfil" (`/profile`, enlazada desde
  el nombre de usuario en la cabecera). `PUT /api/user` reutiliza la misma
  validación de unicidad de email que el registro (ignorando al propio
  usuario); `PUT /api/user/password` exige la contraseña actual (regla
  `current_password:sanctum` — por defecto valida contra el guard `web`, hay
  que indicar `sanctum` explícitamente) antes de aceptar la nueva.
- Imágenes de juegos y avatar de usuario, vía URL (sin subida de archivos:
  Render free tier tiene disco efímero, así que cualquier archivo guardado
  en el propio servidor desaparecería en el siguiente despliegue — ver
  `api/README.md`). Los juegos ya tenían `image_url` desde la importación de
  BGG pero nunca se mostraba en ningún sitio; ahora se ve en la colección y
  en el selector (`GameThumbnail.vue`, con el icono del dado de la PWA como
  imagen de repuesto si no hay ninguna), y el alta/edición manual tiene tanto
  un campo para pegar cualquier URL como un botón "Rellenar desde BGG" que
  consulta `GET /api/bgg-lookup/games/{bggId}` (nuevo `BggClient::fetchGameByBggId`,
  una sola llamada a `/thing` — a diferencia de la importación de colección,
  esta consulta es síncrona, sin el estado `202` de exportación en curso).
  El avatar del usuario (`UserAvatar.vue`, con inicial de repuesto si no hay
  imagen) se recupera automáticamente de su cuenta de BoardGameGeek si
  indica su usuario en "Mi perfil": `ProfileController::update` llama a
  `BggClient::fetchUserAvatar()` solo cuando el usuario de BGG cambia (no en
  cada guardado) y de forma best-effort — un fallo aquí (BGG caído, sin
  token, usuario inexistente) nunca bloquea el resto del guardado del
  perfil, simplemente no hay avatar.
- Interruptor de modo claro/oscuro explícito (`ThemeToggle.vue`, icono de sol
  o luna junto al usuario en la cabecera), con el mismo patrón que
  `CV_Optimizer_AI`: la elección se guarda en `localStorage`
  (`ludodex-theme`) y un script en `index.html` la aplica antes de que
  pinte la página para no dar el flash del tema equivocado al recargar. Sin
  elección explícita, `prefers-color-scheme` sigue decidiendo igual que
  antes — el interruptor no cambia el comportamiento por defecto, solo
  permite anularlo.
- El modo de juego (cooperativo/competitivo) en el alta y edición manual de
  un juego pasa de dos casillas independientes a un radio de tres opciones
  (Cooperativo / Competitivo / Ambos, ninguna marcada por defecto — antes
  "Competitivo" venía premarcado). El dato sigue siendo dos flags
  independientes en la base de datos (un juego por equipos puede ser
  cooperativo y competitivo a la vez, ver el fix de `is_competitive` más
  abajo), el radio solo simplifica la elección en el formulario mapeando
  sus tres opciones a esa pareja de booleanos.
- Botón "Solo" junto al campo de jugadores en "¿A qué jugamos?": pone
  Jugadores a 1 de un toque (mismo efecto que escribirlo a mano, ya que
  ambos alimentan el mismo filtro) en vez de tener que abrir el teclado
  numérico en móvil para el caso más común.
- Filtro de "Género" en "¿A qué jugamos?" (mismo campo `categories` que ya
  existía en el alta/edición de juegos, no una taxonomía nueva): solo
  ofrece como opciones las categorías presentes en juegos marcados como
  "Lo tengo", para no mostrar un género que nunca podría dar resultados en
  este selector.
- `TagInput.vue` (usado para mecánicas y categorías en el alta/edición de
  juegos) pasa de un `<input>` con `<datalist>` a un combobox propio: al
  hacer clic o enfocar el campo se listan todas las sugerencias que aún no
  se han elegido, sin esperar a que el usuario empiece a escribir, y la
  lista se sigue acotando a medida que escribe. Se mantiene la posibilidad
  de escribir un valor nuevo que no esté en la lista y añadirlo con Enter.
- Primeros tests con Vitest + Vue Test Utils en el frontend (hasta ahora
  toda la cobertura automática era del backend, vía Pest): `TagInput.vue`
  (sugerencias al enfocar, filtrado al escribir, alta de texto libre,
  no-duplicados), el radio de modo de `GameForm.vue` (mapeo a/desde los
  dos booleanos independientes) y los filtros de `PickerView.vue` (solo
  juegos "Lo tengo" y nunca expansiones, jugadores/género/modo, atajo
  "Solo").

### Corregido

- El favicon (`favicon.ico`) seguía siendo el genérico de la plantilla
  create-vue: el resto de iconos PWA se generaron y sustituyeron en el
  commit que añadió "Añadir a pantalla de inicio", pero `favicon.ico` nunca
  se tocó desde el scaffolding inicial. De paso, todos los iconos (favicon,
  apple-touch-icon, iconos del manifest) pasan a un diseño con más cuidado
  visual: fondo con degradado en vez de color plano, el dado con sombra
  suave y ligeramente inclinado (menos "icono estático", más "dado
  lanzado"), y un pequeño brillo en cada pip. La variante maskable mantiene
  el dado sin inclinar y con más margen respecto al borde, dentro de la
  "zona segura" recomendada para iconos enmascarables. `favicon.ico` pasa a
  ser un .ico real de dos tamaños (16 y 32 px, PNG embebido en cada
  entrada) en vez de heredar el archivo de la plantilla.
- En "¿A qué jugamos?": el campo "Jugadores" empezaba vacío con un
  placeholder ("Cuántos sois") que no cabía junto al botón "Solo" a ese
  ancho y quedaba cortado; ahora arranca con un valor por defecto de 2 (el
  caso más común al abrir la página), y el botón "Solo" respeta ese valor
  por defecto al desactivarse en vez de dejar el campo vacío. También se
  corrige el botón "Buscar", que quedaba alineado con las etiquetas en vez
  de con los controles del formulario (un separador invisible del alto de
  una etiqueta lo baja a la misma línea que el selector de Género).
- El filtro de jugadores/duración del selector dejaba de funcionar (ocultaba
  todos los juegos) en cuanto se vaciaba el campo tras haber escrito algo:
  `v-model.number` en Vue deja el valor como cadena vacía `""` (no `null`)
  cuando el campo queda vacío, y `"" < 3` se evalúa como `0 < 3` en
  JavaScript — así que la ausencia de filtro se interpretaba como "0
  jugadores", por debajo del mínimo de cualquier juego. Encontrado probando
  el selector en vivo con datos reales. Corregido normalizando el valor del
  filtro antes de aplicarlo (cualquier cosa que no sea un número finito
  cuenta como "sin filtro").
- La migración de `games` fallaba en Postgres (no en SQLite, usado en tests
  locales) con `SQLSTATE[42830]: no unique constraint matching given keys`
  al crear la clave foránea autorreferenciada `base_game_id → games.id`:
  Postgres procesa el comando implícito de clave primaria de un blueprint
  después de sus comandos explícitos de clave foránea, así que la FK se
  intentaba crear antes de que `id` tuviera su primary key. Encontrado en el
  primer despliegue real contra Neon. Corregido separando la FK en su propia
  llamada `Schema::table(...)` justo después de `Schema::create(...)`.
- La API devolvía `500` en vez de `401` en peticiones sin token cuando el
  cliente no mandaba `Accept: application/json` (p. ej. abrir un endpoint
  directamente en el navegador): el manejador por defecto de
  `AuthenticationException` intenta redirigir a una ruta `login`, que no
  existe en esta API pura. No es un bug real (el frontend sí manda ese
  header), pero se detectó verificando el despliegue con curl.
- Las migraciones fallaban de forma intermitente contra la cadena de conexión
  *pooled* de Neon (`-pooler` en el host, PgBouncer en modo transacción):
  transacciones DDL con varias sentencias dentro de la misma migración
  quedaban en estado `SQLSTATE[25P02]` (transacción abortada) sin mostrar el
  error real de la primera sentencia fallida. Solucionado usando la conexión
  directa de Neon (sin `-pooler`) como `DB_HOST` — con el tráfico de un
  proyecto personal no hace falta el pooler, y evita esta clase de fallos
  opacos en DDL transaccional.
- La importación desde BGG marcaba `is_competitive` como la negación exacta
  de `is_cooperative` (`BggImportService::upsertGames`), contradiciendo el
  propio comentario de la migración de `games` ("no es un either/or
  estricto... puede ser ninguno o ambos"): un juego semi-cooperativo o por
  equipos (cooperativo dentro del equipo, competitivo entre equipos) quedaba
  marcado como no competitivo solo por ser cooperativo, y cualquier fallo al
  obtener el detalle de BGG (sin mecánicas/categorías) forzaba
  `is_competitive = true` sin ninguna señal real. Encontrado revisando la
  lógica de importación, no en producción. Corregido calculando
  `is_competitive` de forma independiente (a partir de la ausencia de la
  mecánica "Solo / Solitaire Game", no de la negación de cooperativo).
- Los mensajes de validación de la API salían en inglés (`email must be a
  valid email address`) a pesar de que toda la interfaz está en español:
  Laravel usa `APP_LOCALE=en` por defecto y el proyecto nunca había añadido
  traducciones. Corregido con `lang/es/{validation,auth,passwords}.php` y
  `APP_LOCALE=es` (con `APP_FALLBACK_LOCALE=en` como red de seguridad para
  cualquier clave sin traducir).
- El interruptor de tema mostraba el icono equivocado en la primera carga
  sin elección guardada: `useTheme.ts` asumía `'dark'` cuando no encontraba
  el atributo `data-theme`, en vez de comprobar qué tema decidía realmente
  `prefers-color-scheme` en ese navegador. Con un sistema en modo claro, la
  página se veía clara pero el icono ofrecía "cambiar a modo claro" (icono
  de luna) en vez de "cambiar a modo oscuro" — el primer clic no cambiaba
  nada visualmente, solo corregía el icono. Encontrado probándolo en el
  navegador antes de publicarlo. Corregido consultando
  `matchMedia('(prefers-color-scheme: light)')` como valor inicial cuando
  no hay tema guardado.

### Documentado

- **Bloqueante externo, no de esta app**: BoardGameGeek dejó de ofrecer su
  API XML sin autenticación — ahora exige registrar la aplicación en
  <https://boardgamegeek.com/using_the_xml_api> y usar un token de
  aplicación como `Authorization: Bearer` en cada petición. Descubierto al
  intentar verificar el hito 3 contra una colección real (la API respondía
  `401` con `WWW-Authenticate: Bearer realm="xml api"`). Solicitud de
  aplicación ("LudoDex") ya enviada a BGG el 2026-08-08, estado `pending`;
  BGG avisa que la revisión puede tardar una semana o más. El código ya
  soporta el token vía `BGG_APPLICATION_TOKEN` (falla con un mensaje claro,
  no un 401 en crudo, si no está configurado) — la verificación con una
  colección real queda pendiente de que BGG apruebe la solicitud.
