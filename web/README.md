# LudoDex Web

SPA en Vue 3 (Composition API, Pinia, Vue Router, vue-i18n, TypeScript) para
[LudoDex](../README.md). Consume la [API](../api/README.md) por HTTP con un
token Bearer guardado en `localStorage`.

## Instalación

```bash
npm install
cp .env.example .env.local   # ajusta VITE_API_URL si la API no corre en localhost:8000
npm run dev
```

## Scripts

```bash
npm run dev          # servidor de desarrollo
npm run build         # type-check (vue-tsc) + build de producción
npm run lint          # ESLint (con --fix)
npm run format         # Prettier
npm run test:unit      # Vitest
npm run e2e            # Playwright (de principio a fin, con axe)
```

### Enlace público de la colección

- **Gestionarlo:** tarjeta "Compartir mi colección" en Perfil
  (`components/ShareCollectionCard.vue`, store `stores/shareLink.ts`): crear el
  enlace con su caducidad (7 días por defecto; 30, 90 o nunca), copiarlo, ver
  cuándo caduca y cuántas visitas lleva, generar uno nuevo (invalida el anterior)
  o dejar de compartir (con confirmación).
- **Verlo:** `/c/:token` (`views/PublicCollectionView.vue`), pública y de solo
  lectura: "Colección de <nombre>", buscador, filtro por número de jugadores y
  expansiones ocultas por defecto. No usa ningún store de la app ni los juegos de
  quien mira. Un enlace caducado, revocado o inventado muestra el mismo mensaje.
  `functions/c/[token].ts` añade `X-Robots-Tag: noindex` a todo lo que cuelga de `/c/`.
- Detalle del API y de qué datos salen (y cuáles no) en `api/README.md`.

### Pruebas de principio a fin (`npm run e2e`)

`e2e/smoke.spec.ts` prueba la app real (el build de producción) contra el API
real de Laravel con una SQLite desechable, en un Chrome de verdad: que un juego
guardado en el API sale en la colección y en "¿A qué jugamos?", que un token no
válido lleva al login y no a una pantalla rota, que la política de privacidad abre
sin sesión, que un enlace público de colección se ve sin cuenta (con los juegos y el
nombre del dueño pero sin la lista de deseos) y deja de funcionar al revocarlo, que el
dueño lo crea desde el Perfil y lo abre alguien sin cuenta, y que navegar entre
páginas deja un único `<main>` sin romper el CSP. `e2e/friends.spec.ts` hace que dos
cuentas se hagan amigas y comparen colecciones, `e2e/csv-import.spec.ts` importa un CSV de
BGG desde la interfaz y `e2e/accessibility.spec.ts` pasa axe (WCAG 2.1 AA) por las
pantallas principales en tema claro y oscuro. `e2e/plays.spec.ts` apunta, corrige y borra una
partida, y cierra sesiones y descarga los datos desde el perfil; `e2e/layout.spec.ts` recorre las
pantallas de 320 a 1280 px y falla si alguna se desborda a lo ancho (13 pruebas). Los tests unitarios no
ejercitan el conjunto. Los juegos de prueba llegan por CSV y el API de los e2e arranca
sin las claves de BGG ni de DeepL: ninguna prueba llama a servicios externos.

- **Seguridad:** el API arranca con `DB_CONNECTION=sqlite` y su propia base en
  `api/database/e2e.sqlite`, y el `migrate:fresh` usa `--database=sqlite`
  explícito: aunque `api/.env` apunte a Neon, nunca toca otra base.
- **Requisitos:** Chrome instalado (usa `channel: 'chrome'`) y PHP con sqlite.
- **En CI** es el trabajo `e2e`, que **bloquea el despliegue de la API** si falla, con
  opcache/JIT desactivados en PHP: el API de pruebas es un proceso largo y con ellos activos se vio un fallo
  del motor en PequeDex. Aparte, el trabajo `audit` ejecuta
  `npm audit --omit=dev` y tampoco bloquea el despliegue: un aviso nuevo de un
  tercero pone el CI en rojo para que se vea, sin impedir publicar un cambio
  ajeno.

### Seguridad y caché del frontend (CSP y `_headers`)

- **CSP** como `<meta>` en el `index.html` del build (plugin en `vite.config.ts`,
  solo en el build): scripts solo propios más el script del tema por su hash
  (calculado al compilar, así que editarlo no rompe la política), conexiones solo al
  propio origen y al API (`VITE_API_URL`), imágenes de cualquier `https` (portadas de
  BGG y las URL de cada usuario), `data:` y `blob:`. El e2e falla ante cualquier
  violación.
- **`public/_headers`** (Cloudflare Pages) para lo que un `<meta>` no puede poner:
  `X-Frame-Options: DENY` y `frame-ancestors 'none'` (nadie puede incrustar la app),
  `Cross-Origin-Opener-Policy: same-origin`, `Permissions-Policy` sin cámara, micrófono, ubicación ni pagos, y `/assets/*` con
  `Cache-Control: max-age=31536000, immutable` (llevan hash en el nombre; antes se
  revalidaban en cada visita).
- `vite.config.ts` exporta una función (necesita el modo para leer `VITE_API_URL`):
  `vitest.config.ts` la resuelve antes de fusionarla.

### Accesibilidad: teclado, contraste e idioma

- **Cada página se anuncia.** El título sale de `meta.titleKey` de la ruta (`usePageTitle()` lo
  cambia en las que dependen de un dato, como la ficha de un amigo) y, tras navegar, `App.vue`
  lleva el foco al `h1`. El primer tabulador ofrece "Saltar al contenido".
- **`components/TabList.vue`** (Importar y ficha de un amigo) y **`TagInput.vue`** se manejan con
  las flechas, Inicio, Fin, Intro y Escape.
- **Botones repetidos** en una lista: su nombre incluye el juego o la persona
  (`common.actionFor`, "Editar: Catan").
- **Formularios que sustituyen al botón que los abre** (`PlayForm.vue`): cogen el foco al abrirse y
  lo devuelven al cerrarse. El botón se oculta con `v-show`, no con `v-if`, para que siga ahí.
- Para texto en el color principal, `--color-primary-hover`: `--color-primary` no llega a 4,5:1.
- El texto claro sobre el verde principal (botones, chips activos, iniciales del
  avatar, burbuja del scrubber) usa `--color-primary-solid` (5,23:1; antes 3,58:1, por
  debajo del mínimo de 4,5:1). Enlaces, gráficas y bordes siguen con
  `--color-primary`.
- `setLocale()` (`src/i18n/index.ts`) mantiene `<html lang>` en el idioma elegido:
  `index.html` sale con `lang="es"`.

### `npm audit` limpio (dependencias de desarrollo incluidas)

`npm audit` se mantiene en 0, con y sin `--omit=dev`. Lo que se ha resuelto:

- **`braces` ≤ 3.0.3** ("stack-exhaustion denial of service", GHSA-vfj7-8cjw-p6xm):
  no tenía versión corregida; llegaba por `@vue/eslint-config-typescript` →
  `fast-glob` → `micromatch` → `braces`. Se quitó la causa: `eslint.config.ts`
  usa `typescript-eslint` y `vue-eslint-parser` directamente (ese paquete solo
  añadía este cableado) y `@vue/eslint-config-typescript` ya no es dependencia.
  El lint se comprobó igual que antes: sigue marcando `any` y variables sin
  usar en `.ts` y en `.vue`.
- **`follow-redirects` 1.16.0** (cabeceras con credenciales entre redirecciones;
  llega por axios y solo se usa en Node, no en el navegador), **`shell-quote`**
  (crítico, herramientas de desarrollo), **`brace-expansion`** y
  **`postcss-selector-parser`**: `npm audit fix`, solo cambia el lockfile.

## Estructura relevante

- `src/lib/api.ts` — instancia de axios con interceptor que añade el token
  Bearer a cada petición.
- `src/lib/apiWaking.ts` — enciende el aviso "El servidor se está despertando…"
  (en `App.vue`) cuando una petición lleva 5 s sin respuesta y la API no había
  contestado nada en 10 minutos, o sea, cuando Render la está arrancando. Los
  interceptores de `api.ts` lo avisan al salir cada petición y al llegar cualquier
  respuesta (también un error HTTP). Igual que en MIRA.
- `src/components/GameMeta.vue` + `src/lib/gameMeta.ts` — jugadores, duración y
  año de un juego sobre el velo de su portada, en las cuatro vistas que los
  enseñan. `formatRange()` junta los extremos iguales ("2", no "2–2") y el que
  falta ("5", no "–5").
- `src/lib/playFormat.ts` — duraciones ("6 h", "3 h 30 min"), la fecha de una
  partida leída como local y `groupPlaysByMonth()` para la lista de partidas por
  mes (cuenta las repeticiones como el resumen del servidor y marca incompleto el
  último mes mientras queden páginas).
- Fuentes: `main.ts` importa `@fontsource-variable/inter` (texto, `--font-sans`)
  y `@fontsource-variable/bricolage-grotesque` (`--font-display`: títulos, nombres
  de juego y partidas). Servidas con la app porque la CSP solo admite
  `font-src 'self'`.
- `src/lib/bootstrap.ts` — **la app se abre con UNA petición** en vez de ocho.
  Antes, al arrancar salían a la vez `/user`, `/friends`, `/friends/requests`
  (dos veces), `/friends/blocks`, `/games`, `/mechanics` y `/categories` contra un
  servidor de 4 trabajadores en la CPU mínima de Render (medido: sueltas ~450 ms,
  juntas 1,5-2 s, y la lista de juegos no terminaba hasta +3 s). Ahora
  `App.vue` llama a `prefetchBootstrap()` cuando hay sesión (antes de que ninguna
  vista pida lo suyo) y los tres stores recogen SU parte con
  `takeBootstrap('user' | 'friends' | 'games')` en su `fetchAll()` /
  `fetchCurrentUser()` de siempre: **una vez por parte** y solo si la respuesta
  tiene menos de 30 s. Si no hay respuesta (falló, aún no existe en el API, esa
  parte ya se recogió, o pasó el tiempo), devuelve `null` y el store pide lo suyo
  como antes: es un atajo, nunca el único camino (por eso un despliegue del front
  anterior al del API no rompe nada). La última respuesta se guarda en
  `localStorage` (`ludodex.bootstrap`, ligada al final del token de la sesión)
  con su `ETag` y se reenvía en `If-None-Match`: si no ha cambiado nada, el API
  contesta **304 sin cuerpo** y se usa lo guardado, sin transferir ni
  reconstruir la colección. Con la base ya en Fráncfort, abrir la app pasó de
  8 peticiones y +3,1 s a 1 petición de ~0,2-0,4 s. `resetBootstrap()` (al cerrar
  sesión, en `auth.clearSession()`) borra también esa copia. El API tiene que
  exponer `ETag` por CORS (`config/cors.php`) o el navegador no lo deja leer.
- `src/stores/auth.ts` — store de Pinia: sesión (usuario + token), acciones de
  registro/login/logout, y restauración de sesión al recargar la página (el
  usuario sale de la petición de arranque si está; si no, de `GET /user`).
- `src/router/index.ts` — rutas, guard de navegación (`requiresAuth` /
  `guestOnly`) y `scrollBehavior` (restaura la posición de scroll guardada
  cuando la navegación es un "atrás" real — botón atrás del navegador, o
  `router.back()`/`forward()`/`go()` — y solo en ese caso; una navegación
  normal hacia una página nueva sigue empezando arriba). Guardar o
  eliminar en `EditGameView.vue` usan `router.back()` en vez de
  `router.push()` precisamente para aprovechar esto: sin ello, volver de
  editar un juego a mitad de un scroll largo de la colección siempre
  devolvía a la parte superior de la página.
- `src/stores/games.ts` — store de Pinia: colección del usuario, catálogo de
  mecánicas/categorías, altas y borrados. `fetchAll()` recoge su parte de la
  petición de arranque (ver `lib/bootstrap.ts`) antes de pedir nada. **Las listas
  ya no traen la sinopsis de BGG** (`description`, `description_es`, ~1 KB por
  juego: el 55 % de `GET /api/games`): son opcionales en `Game` y las pide
  `fetchDescription(gameId)` a `GET /api/games/{id}/description`, **una vez por
  sesión y juego** (caché en `descriptions`; un fallo no se cachea, así que
  reabrir reintenta; una traducción hecha después actualiza la caché).
- `src/components/GameDetailModal.vue` — el modal de detalle de un juego, el único
  que muestra la sinopsis: si el juego llega sin ella (`description === undefined`,
  como en las listas) la pide al abrirse y mientras tanto enseña un indicador de
  carga; si la petición falla, muestra un error (no "este juego no tiene
  descripción", que sería mentira). Lo usan Colección, "¿A qué jugamos?",
  Partidas y las partidas de un amigo, sin que ninguno de ellos tenga que
  cambiar nada.
- `src/components/TagInput.vue` — selector de mecánicas/categorías como
  "tags", con autocompletado (lista propia, `role="listbox"`) contra el catálogo existente y
  alta de nuevas sobre la marcha.
- `src/components/PlayForm.vue` — apuntar o corregir una partida a mano; lo usan la ficha del juego y
  Partidas. Las importadas de BGG no se editan aquí (`is_manual`).
- `src/components/PlayMonths.vue` / `TopPlayed.vue` + `src/composables/useCountUp.ts` — la lista por
  meses y las estadísticas, compartidas entre Partidas y la ficha de un amigo.
- `src/components/GameThumb.vue` — portada pequeña de una lista: la miniatura de BGG, si no la
  original y, si no, el icono de la app.
- `src/lib/gameSort.ts` + `src/composables/useGameSort.ts` — orden de la colección y del selector:
  los juegos sin el dato van al final en los dos sentidos. Los nombres se comparan con
  `compareNames()`, que ordena los números como números.
- `src/stores/listFilters.ts` — filtros y orden de la colección y del selector; viven mientras la
  app está abierta y se borran al cerrar sesión.
- `src/components/SessionsCard.vue` / `ExportDataCard.vue` — tarjetas del perfil: dispositivos con la
  sesión abierta (el nombre sale de `src/lib/deviceName.ts`) y descarga de datos.
- `src/lib/storage.ts` — `localStorage` con respaldo en memoria. Con el almacenamiento bloqueado, el
  navegador lanza una excepción solo por leerlo: nadie debe usar `localStorage` directamente.
- `src/views/DashboardView.vue` / `AddGameView.vue` — listado de la colección
  y formulario de alta manual.
- `src/composables/useCollectionScrubber.ts` / `src/assets/scrubber.css`
  — la tira de salto rápido (letras/décadas/tramos de ranking) que
  comparten `DashboardView.vue` y `PickerView.vue`; ver su propia sección
  más abajo.
- `src/views/ImportBggView.vue` — importación desde BGG con tres pestañas:
  por usuario (*polling* cada 3s contra el estado de la importación; vive en
  `src/stores/bggImport.ts`, así que sigue en cualquier pantalla y `App.vue` lo
  retoma al abrir la app y avisa al terminar), desde
  el CSV que exporta la propia colección de BGG, o el historial de partidas
  (las dos últimas son síncronas, sin *polling*). Los nombres de pestaña
  ("Por usuario"/"Desde CSV"/"Partidas") mezclan a propósito método y tipo
  de dato: las dos primeras son dos métodos distintos de importar lo mismo
  (la colección), así que llamar a la primera "Colección" en vez de "Por
  usuario" daría a entender que la de CSV no lo es — Partidas no tiene ese
  problema porque solo existe un método para ella. Los campos de usuario de
  BGG (aquí y en el panel de reimportar de `PlaysView.vue`) se rellenan de
  entrada con `auth.user.bgg_username` si el perfil tiene uno guardado —
  siguen siendo un `ref` local normal, así que se pueden editar o borrar
  sin que eso toque el perfil.
- `src/views/PlaysView.vue` — página "Partidas": lista el historial de
  partidas ya importado (paginado, con "cargar más" y numeración
  correlativa que no se reinicia por página); el formulario de
  importación inicial vive en `ImportBggView.vue`, no aquí. El botón junto
  al título despliega un panel para reimportar (mismo import incremental,
  con el usuario de BGG ya prellenado si el perfil tiene uno guardado) sin
  salir de la página — junto al
  título y no al buscador, ya que es una acción de página, no de
  búsqueda. El buscador por nombre de juego filtra en el backend (`GET
  /api/plays?search=`), no en el cliente como Colección/¿A qué jugamos? —
  la lista está paginada, así que un filtro local solo vería la página ya
  cargada. "Apuntar partida" abre `PlayForm.vue` con los juegos de la colección.
  Encima de la lista, un bloque de estadísticas (`GET
  /api/plays/stats`) con partidas jugadas, juegos distintos, tiempo total
  y un top 3 de más jugados — agregado en el backend sobre todo el
  historial, no derivado de `plays.entries` (que solo tiene las páginas ya
  cargadas); se refresca también tras reimportar.
- `src/views/PickerView.vue` — selector "¿A qué jugamos?": filtra la
  colección propia en el cliente por jugadores, duración, modo de juego y
  complejidad (tramos de BGG: hasta 2, de 2 a 3 y desde 3). "Elige por mí" propone
  uno al azar de los que pasan los filtros.
  El selector "Jugar con" (solo visible si tienes amigos) amplía el
  conjunto filtrado a la unión con la colección de un amigo — ver
  `friends.ts` más abajo.
- `src/stores/friends.ts` — store de Pinia: amigos aceptados, solicitudes
  entrantes/salientes, usuarios bloqueados (`fetchAll()` recoge su parte de la
  petición de arranque, ver `lib/bootstrap.ts`; y `refreshIncomingRequests()` no
  vuelve a pedir las solicitudes si se trajeron hace menos de 5 s, para no
  repetir `friends/requests` en el primer cambio de ruta tras abrir la app), y la
  búsqueda/comparación de
  colección que usa tanto `FriendsView.vue` como el "Jugar con" del
  Picker. `src/stores/friendDetail.ts` es la store aparte de la propia
  ficha de un amigo (`FriendDetailView.vue`) — deliberadamente
  independiente de `friends.ts` para no arriesgar datos obsoletos si se
  navega entre el Picker y esa ficha (ver el propio comentario de
  `fetchCollectionComparison()`).
- `src/views/FriendsView.vue` — buscar/pedir/aceptar amistad, lista de
  amigos y de bloqueados. "Quitar amigo" es la única acción que pide
  confirmación (doble clic, mismo patrón que borrar un juego); bloquear,
  aceptar y las demás son de un clic.
- `src/views/FriendDetailView.vue` — ficha de un amigo: pestañas de
  colección compartida (en común / solo mía / solo suya) y su historial
  de partidas. Si el amigo tiene `share_collection`/`share_plays`
  desactivado en su perfil, la pestaña afectada muestra un aviso propio
  en vez de ocultar la ficha entera.

## Breakpoints del header (`App.vue`)

La cabecera (marca, nav de 4 enlaces, avatar, sesión) tiene varios ajustes
progresivos por ancho, cada uno acumulativo con los anteriores (`max-width`,
no rangos exclusivos por tipo de dispositivo):

| `max-width` | Qué hace |
|---|---|
| `872px` | Oculta el nombre junto al avatar y evita que "Cerrar sesión" se parta en dos líneas |
| `786px` | "Cerrar sesión" pasa de texto a solo icono |
| `702px` | Oculta el texto "LudoDex" (queda solo el dado 🎲) y el avatar salta al extremo izquierdo del header, junto al dado |
| `618px` | El dado desaparece por completo; el avatar se queda solo, anclado a la izquierda |
| `576px` | El nav de 4 enlaces se sustituye por un botón ☰ que despliega un panel vertical |

Los umbrales exactos (872/786/702/618/576) salieron de medir en el propio DOM
los anchos reales de marca/nav/sesión al añadir un 4º enlace ("Partidas"),
no de valores estándar de diseño — si se añade o quita algún enlace del nav,
hay que volver a medir en vez de asumir que siguen siendo válidos.

## Breakpoints del toolbar de Colección (`DashboardView.vue`)

`.dashboard-toolbar` es una única rejilla CSS Grid (título, buscador+tipo,
orden+extras); varias filas comparten columnas para poder "acoplar"
controles entre filas (p. ej. eliminar/añadir alineados con la fila de
orden). Igual que en `App.vue`, cada ajuste es acumulativo (`max-width`):

| `max-width` | Qué hace |
|---|---|
| `850px` | Vaciar/Añadir pasan a solo icono, agrupados con el toggle de vista a la derecha. Buscador+tipo no se parten en dos líneas. La rejilla colapsa a una sola columna (antes `1fr auto`) — la segunda solo la usaban Vaciar/Añadir en su formato con etiqueta, ya ocultos aquí; dejarla reservada sin contenido dejaba el grupo vista/vaciar/añadir 16px corto del borde real (ver segunda lección más abajo). |
| `740px` | Buscador+tipo y orden+extras ya no caben en una línea → dos filas de grid. Vaciar/Añadir recuperan su etiqueta de texto. |
| `671px` | Vaciar/Añadir vuelven a solo icono. |
| `583px` | Buscador+tipo ocupan el 100% de la primera línea. Orden, su toggle, vista, eliminar y añadir se agrupan a la izquierda en la segunda línea. |
| `389px` | Vista sube a la línea del título (a la derecha). Eliminar y añadir se agrupan juntos en la línea de orden (a la derecha, eliminar primero). `.search-group` deja de ser parte de la rejilla compartida y pasa a ser una fila flex propia de ancho completo — el buscador y el select de tipo se reparten el espacio de forma proporcional entre sí (`flex: 1` ambos), sin depender de las columnas de eliminar/añadir/orden. El título parte en dos líneas a este ancho (título y contador), haciendo más alta la fila de la rejilla que comparte con el toggle de vista — `align-self: end` (en vez del `align-items: center` general del toolbar) alinea el toggle a la altura del contador en vez de centrarlo entre ambas líneas. |

Dos lecciones de CSS Grid que costó descubrir y que conviene recordar si se
retoca este bloque:
- Una columna `auto` (o un `minmax(N, 1fr)` con `N` fijo) se dimensiona según
  el contenido más ancho que comparta esa columna **en cualquier fila** —
  un botón con etiqueta de texto (como el toggle "A → Z") compartiendo
  columna con un botón de solo icono lo estira a su mismo ancho.
- `min-width: 0` (o `minmax(0, 1fr)`) es necesario para que una columna
  pueda encoger por debajo del contenido de sus propios controles (mismo
  motivo por el que un `select` con una opción larga puede impedir que su
  columna encoja) — sin él, la rejilla se desborda en vez de comprimirse.
- `column-gap` se reserva entre dos columnas aunque una de ellas esté
  vacía (sin ningún elemento dentro) — un `margin-left: auto` pensado
  para llegar al borde real del contenedor se queda corto exactamente
  ese hueco si la rejilla sigue teniendo una segunda columna sin usar,
  en vez de haberla colapsado a una sola.

### Campo de texto de "Vaciar biblioteca" — ancho fluido por debajo de 404px

`.clear-confirm-row` (el input "Escribe N para confirmar" + los botones
Cancelar/Vaciar) mantenía el input a un `min-width: 160px` fijo hasta
366px, donde saltaba de golpe a un `max-width: 115px` — bien calibrado
en ese único punto, pero nada lo encogía entre medias, así que entre
404px y 367px la fila se desbordaba y Vaciar caía a su propia línea
(reportado directamente). Ahora el input encoge de forma continua en
ese rango entero, con un `clamp()` interpolado a mano entre dos puntos
(misma técnica que la tira de salto rápido más abajo, incluido el
motivo de escribir la pendiente como un número pegado a `vw` en vez de
como una división dentro de `calc()`): 160px a 404px — el mismo valor
que ya le daba `flex: 1` justo ahí, para que no haya salto visible en
el punto donde empieza a aplicarse la media query — hasta 100px a
353px (pedido directamente, comprobado contra un dispositivo real más
estrecho que los 366px para los que se ajustó originalmente esta fila).
Por debajo de 353px el propio suelo de `clamp()` mantiene el input en
100px, el mismo efecto que tenía el punto de ruptura fijo antes de
hacerse fluido.

### Tira de salto rápido — letras, décadas o tramos de ranking (prototipo)

Compartida entre "Tu colección" y "¿A qué jugamos?" vía el composable
`useCollectionScrubber` (`src/composables/useCollectionScrubber.ts`) y
una hoja de estilos global (`src/assets/scrubber.css`, importada desde
`main.css`) — la mecánica (arrastre, cajones, desvanecido por
proximidad...) es la misma pieza no trivial en ambas páginas, así que
duplicarla en vez de compartirla habría significado aplicar cada ajuste
futuro dos veces. Cada vista solo aporta su propia referencia a la
lista (`listRef`), su propio `pool` (`games.collection` en Colección,
`playable` — los juegos jugables, sin expansiones sueltas — en el
selector) y su propio `filtered`.

Solo se muestra mientras `sortCriterion` es `'name'`, `'year'` o `'rank'`
y hay más de 12 juegos en `filtered`. Un único elemento fijo
(`.az-scrubber`, `position: fixed`) hace de zona de detección y de tira
visual a la vez, para los tres modos.

Cada `<li>` de la lista lleva sus tres atributos siempre calculados,
independientemente de cuál esté en uso: `data-letter` (primera letra del
nombre, mayúscula, sin acentos vía `normalize('NFD')` + regex de marcas
combinantes), `data-year-bucket` (década del `year_published`,
`Math.floor(year / 10) * 10`, o `'?'` si no tiene año conocido) y
`data-rank-bucket` (tramo fijo del `bgg_rank` — `≤100`/`101-500`/
`501-1k`/`1k-5k`/`5k+`/`?`). El punto vertical donde cae el puntero
dentro de la tira (`clientY` relativo a su propio
`getBoundingClientRect()`) se traduce a un índice sobre `scrubberBuckets`
(la lista de "cajones" del modo activo) — no se calcula cajón por
`<span>` individual, lo que permite arrastrar de un tirón sin perder
eventos entre ellos (`setPointerCapture` en el `pointerdown` mantiene los
`pointermove` dirigidos al mismo elemento aunque el dedo/cursor salga de
sus límites).

Las décadas de año se calculan sobre el `pool` que cada página le pasa
al composable (la colección completa, o los juegos jugables en el
selector), no sobre `filtered` — igual que el alfabeto es una constante
fija en vez de derivarse de lo que hay visible ahora mismo, así los
"cajones" no aparecen ni desaparecen mientras el usuario escribe una
búsqueda, solo cambia cuáles están disponibles (atenuadas si no). Los
tramos de ranking,
a diferencia de las décadas, no se calculan de la colección — son un
`RANK_TIERS` fijo (`preguntado directamente: "Top 100" tiene que
significar siempre el mismo corte, no ir cambiando de umbral según lo
que haya en la colección en cada momento`), ya que el ranking en sí es un
rango casi sin límite superior y la mayoría de juegos no tienen ninguno —
no existe ahí un conjunto pequeño y natural de "un cajón por valor" como
con letras o décadas.

El índice se resuelve sobre `displayBuckets` (un `computed`), no sobre
`scrubberBuckets` directamente — con `sortOrder === 'desc'` el alfabeto
se invierte entero (`[...ALPHABET].reverse()`), para que el orden visual
de la tira siga siempre al mismo orden en el que está la lista debajo:
sin esto, con la lista en "Z → A", tocar arriba de la tira (donde antes
seguía apareciendo "A") saltaba al final de la lista en vez de al
principio. Las décadas y los tramos de ranking se invierten igual, pero
sus respectivos cajones `'?'` (sin año / sin ranking) se quedan siempre
al final en los dos sentidos — esos juegos también se quedan siempre al
final de la propia lista (ver los comentarios del propio sort por año y
por ranking en el `filtered` de cada página), así que a diferencia
de "#" en el alfabeto (que sí reordena junto al resto, al ser un nombre
cualquiera ordenado por `localeCompare` normal), aquí no tendría sentido
que reordenasen.

Esos dos cajones `'?'` solo existen de verdad (`hasUnknownYear`/
`hasUnrankedGame`) mientras al menos un juego de la colección carezca de
año/ranking — si todos lo tienen, ni `yearBuckets`/`rankBuckets` ni
`displayBuckets` los incluyen, y desaparecen de la tira por completo en
vez de quedarse siempre atenuados sin nada que alcanzar (el de año,
preguntado directamente al ponerle año al único juego que no lo tenía).
En la práctica el de ranking casi nunca desaparecerá — la mayoría de
juegos familiares/locales no llegan a tener un ranking BGG — pero se
trata igual por consistencia con el de año, no por necesidad real.

`nearestAvailableBucket` sigue
recorriendo `scrubberBuckets` en su orden canónico (A→Z o década más
antigua primero) para buscar el cajón disponible más cercano — esa
búsqueda es sobre proximidad dentro del propio conjunto de cajones, no
sobre proximidad visual en la tira, así que no le afecta cuál de los dos
órdenes se esté mostrando.

Un cajón sin ningún juego en el filtro/búsqueda actual salta al cajón
disponible más cercano (recorriendo `scrubberBuckets` en ambas
direcciones) en vez de no hacer nada.

Transparencia por proximidad: `opacity: 0.4` en reposo (probado con
`opacity: 0` primero, pero en un móvil real no dejaba ninguna pista visual
de dónde estaba la tira — nada que tocar a ciegas). Un `pointerenter` la
lleva a `opacity: 1`, que es la confirmación de que el toque ha caído
dentro de la tira; un `pointerleave` la devuelve a 0.4. Se probó también
a agrandarla un poco (`scale()`) al revelarse, pero se descartó (pedido
directamente): escalar el contenedor desplaza la posición en pantalla de
cada cajón respecto al propio dedo/puntero que lo está arrastrando,
justo la referencia que el arrastre necesita mantener fija — el tamaño
base de la tira (padding, tamaño de letra) es el que hay que tocar si
hace falta más grande, no un efecto al pasar por encima. El ratón tiene
un hover real antes de
pulsar; el táctil no tiene ninguna señal de "acercarse" antes del
contacto, así que en ese caso el efecto solo llega en el instante del
toque (`pointerdown`) y se deshace explícitamente al soltar (`endScrub`
fuerza `hovering = false` cuando `event.pointerType !== 'mouse'`, ya que
un `pointerleave` no tiene sentido para un dedo que ya no está en
pantalla). `.az-scrubber-bubble` (la burbuja grande que muestra el cajón
actual mientras se arrastra) usa `min-width` en vez de un ancho fijo,
para poder mostrar sin recortarse tanto una sola letra como una década de
4 dígitos ("1990").

Posición horizontal: `right` no es un valor fijo, sino
`max(20px, calc((100vw - var(--content-max-width)) / 2 + var(--space-4) - var(--space-2)))`.
`#app` (en `main.css`) tiene `max-width: var(--content-max-width); margin: 0
auto`, así que `(100vw - var(--content-max-width)) / 2` es exactamente el
margen vacío que queda fuera de `#app` en un monitor ancho (0 o negativo por
debajo de ese ancho, de ahí el `max()`); sumar el padding derecho de `#app`
(`var(--space-4)`) llega hasta el borde real del contenido, y restar
`var(--space-2)` separa la tira de ese borde en vez de pegarla encima.
Anclarla solo a un valor fijo (como al principio) la dejaba pegada al borde
de la ventana del navegador en vez de al de la propia colección — en un
monitor ancho quedaba lejísimos de las tarjetas, flotando sola sobre fondo
vacío. Por debajo de ese ancho, la fórmula converge al propio suelo del
`max()` — subido de `4px` a `14px` (pedido directamente): en un móvil real,
sentarse justo en el borde de la pantalla arriesga a chocar con el gesto de
"atrás"/"adelante" que algunos navegadores/sistemas móviles reconocen ahí.
Y de `14px` a `20px` (pedido directamente de nuevo): seguía sin ser
suficiente margen frente a otro gesto de borde distinto que algunos móviles
reconocen ahí — cambiar de pestaña a mitad de un intento de arrastrar el
tirador, antes de que el propio gesto de arrastre llegue a registrarse.
Esta fórmula es la posición *por defecto* — ver más abajo el tirador que
permite anularla arrastrando la tira a cualquier otro sitio. `--content-max-width` es un
token en `base.css` (no el número `1024px` repetido en dos sitios distintos)
precisamente para que `#app` y esta fórmula no puedan desincronizarse en
silencio si ese ancho cambia algún día — antes de esto, el propio comentario
del código advertía que había que actualizarlos a mano en los dos sitios.

Posición vertical: `top: calc(50% + 40px)` en vez de un `50%` centrado a
secas (pedido directamente, aunque signifique dejar de estar centrada
del todo) — en "¿A qué jugamos?" el botón de mostrar/ocultar filtros
flota justo debajo del título, y a un tamaño de ventana real (1281×866px,
comprobado directamente) la tira centrada llegaba a solaparse con él
unos 15px. Bajar el centro de la tira 40px la aleja de esa zona sin
necesidad de leer la posición exacta del botón desde aquí — más simple,
y no afecta a "Tu colección", que no tiene ese botón.

La burbuja grande (`.az-scrubber-bubble`) no replica ninguna de las dos
fórmulas anteriores en CSS — su `top`/`right` se calculan en JS
(`updateBubblePosition`, en cada `pointermove`) a partir del
`getBoundingClientRect()` real de la propia tira en ese instante, y se
aplican inline. Esto es deliberado desde que la tira pasó a poder moverse
(ver el tirador más abajo): una fórmula CSS paralela solo sabría replicar
la posición *por defecto*, no dondequiera que el tirador la haya dejado.

Tirador para reposicionar la tira entera (pedido directamente): ordenar
por ranking BGG cambia los cajones de una sola letra a tramos como
"101-500" o "1k-5k", mucho más anchos — como la tira se ancla por su
borde derecho (la fórmula de arriba), ese ancho extra crece hacia la
izquierda y en un móvil real llega a tapar por completo el botón de ver
detalles de la tarjeta de al lado. Perseguir el solape ajustando la tira
o el botón cada vez que cambian el criterio de orden o el ancho de
pantalla no escala, así que en vez de eso `.az-scrubber-handle` (el icono
de puntos en la parte superior de la tira) se puede arrastrar para dejar
la tira en cualquier otro sitio de la pantalla. Su `pointerdown`/
`pointermove`/`pointerup` son independientes de los que ya tenía la tira
para saltar a un cajón (`startScrub`/`moveScrub`/`endScrub`, ahora en
`.az-scrubber-buckets`, el div interior que excluye el tirador) — sin esa
separación, no habría forma de distinguir "quiero mover la tira" de
"quiero saltar a la M".

Mover el tirador guarda `{ top, left }` en `localStorage`
(`ludodex-scrubber-position`) y cambia `.az-scrubber` de su
posicionamiento CSS por defecto (`right`/`top`/`transform`, ambos de
arriba) a un `top`/`left` inline fijos, con `right: auto; transform:
none` para que ambos no compitan (un `position: fixed` con `left` y
`right` a la vez, sin `width` explícito, se estira para llenar el hueco
entre los dos en vez de mantener su ancho de contenido). Un doble
toque/clic sobre el tirador vuelve a la posición por defecto, borrando
también lo guardado. La posición se recorta (`clampPosition`) tanto al
arrastrar como en cada `resize` de la ventana, para que la tira entera
siga dentro de la pantalla — sin esto, una posición guardada desde una
ventana ancha podría dejarla fuera del borde de una más estrecha al
reabrir la página.

Tamaño fluido (pedido directamente: que la tira encoja de forma continua
con el ancho de pantalla, no en un salto brusco a un breakpoint):
`font-size`, `padding` y `height` usan cada uno un `clamp()` que
interpola entre un valor mínimo a 360px de ancho de viewport y un
máximo a partir de 1024px (el mismo par de anchos que ya usa la
posición horizontal, por consistencia). El primer intento escribió la
interpolación como `(100vw - 360px) / 664px` (una longitud dividida
entre otra, para obtener una fracción de 0 a 1) — este navegador
descarta silenciosamente cualquier `calc()` que divida una longitud
entre otra longitud (comprobado directamente: la regla, leída desde la
hoja de estilos ya parseada, tenía esas propiedades vacías, no solo mal
calculadas). La solución es no dividir nunca — la pendiente de la recta
se resuelve a mano de antemano y se escribe como un número plano pegado
a la propia unidad `vw` (p. ej. `21.0843vw` es un único valor con
unidad, no una operación), sumado a una constante en `px`; sumar dos
unidades absolutas distintas dentro de `calc()` sí es una operación
siempre soportada. Si estos rangos (mínimo/máximo, 360px/1024px) cambian
en el futuro, hay que resolver la recta de nuevo a mano de la misma
forma, no reintroducir una división.

## Breakpoints del formulario de filtros de "¿A qué jugamos?" (`PickerView.vue`)

`.filters` es un flex-wrap con `gap` partido en `column-gap` (espacio entre
elementos de una misma línea, sin tocar) y `row-gap: 0` incondicional — las
filas quedan pegadas entre sí por defecto; donde hace falta separación se
añade a mano (`margin-top` en el elemento que abre la fila siguiente). El
botón de cambio de vista vive siempre en la barra del título, nunca dentro
del formulario, en cualquier ancho. Cada ajuste es acumulativo (`max-width`
o rango), de más ancho a más estrecho:

| Rango | Qué hace |
|---|---|
| `≥1003px` | Todo cabe en la fila 1 salvo Minutos disponibles + Modo, que quedan en fila 2 y crecen (`flex: 1 1 auto` + `justify-content: space-between`) para llenar el 100% del ancho — antes ese hueco lo ocupaba el botón de vista, embebido en el formulario en este rango. |
| `807-1002px` | Buscar/Jugadores/Estructura en fila 1; Género + Minutos en fila 2 (Género crece para llenarla); Modo + Ordenar por en fila 3. |
| `481-806px` | Género comparte fila 1 con Buscar/Jugadores/Estructura si cabe, si no baja a su propia fila; Ordenar por se reordena tras Minutos/Modo. |
| `481-646px` | Género se mueve a la fila de Modo en vez de tener fila propia. |
| `481-560px` | Género, Minutos, Modo y Ordenar por, cada uno en su propia fila; Estructura se une a Género en la segunda. `margin-top` en Ordenar por, que aquí queda solo en su fila. |
| `≤480px` | Buscar+Jugadores en fila 1; Estructura+Género en fila 2; Minutos (3+2 centrado) en fila 3; Modo (centrado) en fila 4; Ordenar por en fila 5 (con `margin-top`). |
| `≤388px` | `font-size: 12px` en todos los controles del formulario (labels, legends, selects, botones, radios) — a partir de aquí ya no caben con el tamaño normal (14px). |
| `≤352px` | Recorte extra de `gap`/`min-width` en las etiquetas de Minutos disponibles, encima del `font-size: 12px` del tramo anterior, para que el 3+2 se sostenga hasta un móvil real de ~345px. |

Aparte del formulario, `.title-row` (título + contador + botón de vista) es
un flex-wrap propio, sin ningún ajuste hasta un real ~346px: por defecto,
si no caben los tres, el último en orden de flujo (el botón de vista) es
el primero en bajar de línea, y solo si el título + botón tampoco caben
baja también el contador — y cuando ambos acababan compartiendo la
segunda línea, salían en el orden "botón, contador" en vez de "contador,
botón" (un primer intento con `order` invertía la prioridad de quién cede
primero, pero eso mismo determina también el orden visual). `≤346px`
pasa `.title-row` a una rejilla en vez de flex, igual que ya hace el
toolbar de "Tu colección" en su propio tramo estrecho: título en su
propia fila, contador debajo, y el botón en una columna aparte que
abarca ambas filas con `align-self: end` para quedar a la altura del
contador — mismo aspecto en las dos páginas, sin la inconsistencia de
`order`. Sin separación propia entre título y contador al apilarse
(`row-gap: 0`, título y contador quedan pegados a propósito); el aire
respecto al formulario de filtros de debajo vive en el propio
`margin-bottom` de `.title-row` (no en el del `h1`, que deja de ser lo
último del bloque en cuanto algo se apila debajo suyo — reportado
directamente tras notar que faltaba ese margen). El resumen de filtros
colapsado (`.filters-summary`, el texto con los filtros aplicados)
reduce el `padding` heredado de `.card` (1.5rem) a 0.75rem, al ser solo
una línea de texto.

Dos técnicas que se repiten en varios de estos tramos:
- **Forzar un salto de línea real**: un `order` por sí solo no reordena a una
  línea distinta — `flex-wrap` decide la línea de cada elemento por su
  tamaño *hipotético* (el de antes de crecer/encoger), no por su `order`. El
  truco usado aquí es un `.filters::before` vacío con `flex-basis: 100%` y un
  `order` intermedio, que actúa como salto de línea forzado.
- **Recortar `gap`/`padding`/`min-width` antes que perder texto**: en los
  tramos más estrechos (Minutos disponibles, Modo), antes de reducir el
  `font-size` se recortan primero el espacio entre radios y el padding del
  propio `fieldset` — son los mismos tokens de espaciado que en cualquier
  otro sitio de la app (`--space-1`... `--space-4`), nunca valores sueltos
  inventados para la ocasión, salvo cuando ya no queda ningún token por
  debajo de la necesidad real (ahí se pasa a `font-size: 12px`).

## Breakpoints del formulario de alta/edición (`GameForm.vue`)

Compartido entre "Añadir juego" y "Editar juego" — cada ajuste aplica a
los dos por igual. Igual que en el formulario de filtros de arriba, cada
tramo es acumulativo (`max-width`), de más ancho a más estrecho:

| Rango | Qué hace |
|---|---|
| `≤547px` | Jugadores y Duración pasan de compartir fila a ocupar cada uno la suya entera. Mínimo y Máximo crecen para repartirse ese ancho a partes iguales (`.range-input { flex: 1 1 0 }`, antes 70/90px fijos con hueco vacío alrededor) y sus etiquetas se escriben completas ("Mínimo"/"Máximo" en vez de "Min."/"Max."). El sufijo "min" de Duración se saca del flujo normal (`position: absolute`, anclado al padding derecho del `fieldset`) para no competir por ancho con los dos inputs — en flujo normal, esa competencia hacía que Jugadores y Duración repartieran el ancho de forma distinta y sus cajas dejaran de alinearse entre las dos filas. Año de juego/Ranking en BGG/Valoración/Complejidad pasan del mismo modo de un ancho fijo compacto (108px) a una rejilla de 2 columnas iguales (`1fr`), mismo reparto 50/50 que Jugadores/Duración. |
| `≤428px` | "Rellenar desde BGG" se abrevia a "Rellenar" (`Fill from BGG` → `Fill` en inglés) — el botón vive en una fila que no llega a partirse en dos líneas, así que solo puede ceder texto, no altura. |
| `≤366px` | Edad recomendada y Estructura comparten fila sin el `min-width: 140px` que heredan de `.field-row` por defecto (lo necesitan menos que ese mínimo genérico), y Estructura recorta su padding lateral. |
| `≤344px` | "Edad recomendada" se abrevia a "Edad recom." (`Recommended age` → `Rec. age` en inglés). |

## Barra de estado en la app instalada

Reportado en vivo en PequeDex (proyecto hermano) y replicado aquí: al
abrir la app ya instalada como PWA en Android, la barra de estado
(el borde superior) se veía de un color distinto al fondo real de la
cabecera. Causa: `<meta name="theme-color">` en `index.html` estaba
fijo en el teal de acento (`#0d9488`, el mismo color de `--color-primary`
que usan los botones), mientras que el fondo real es `--color-background`
(`#0f172a` en oscuro, el tema por defecto — `#f8fafc` en claro) — Android
pinta la barra de estado de una PWA instalada con `theme-color`, no con
el color de fondo real de la página.

`index.html` pasa de una única etiqueta fija a tres: una
`#theme-color-override` sin `media`, vacía de partida (un `content=""`
es inválido y el navegador la ignora, cayendo a la siguiente que sí
matchee) y dos más con `media="(prefers-color-scheme: light/dark)"`
reflejando `--color-background` de cada tema. El script inline que ya
existía (aplica `data-theme` antes de pintar, para no tener flash del
tema equivocado) se amplía para rellenar también esa etiqueta en la
misma pasada síncrona — tuvo que moverse **después** de los tres
`<meta name="theme-color">` en el documento: el script original vivía
antes, y `getElementById('theme-color-override')` no encontraba nada
todavía en ese punto del parseo (fallo real, encontrado al comprobarlo
en el navegador, no solo leyendo el código). `useTheme.ts` →
`apply()` hace lo mismo cuando el usuario toca el toggle más tarde, sin
necesitar recargar. `manifest.webmanifest` también pasa su `theme_color`
a coincidir con `background_color` (`#0f172a`, el tema oscuro por
defecto), para el instante de splash antes de que cargue el JS.
