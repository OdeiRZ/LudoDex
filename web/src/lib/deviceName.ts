// De más concreto a más general: Edge, Opera y Samsung también dicen "Chrome", y Chrome "Safari".
const BROWSERS: [RegExp, string][] = [
  [/Edg(A|iOS)?\//, 'Edge'],
  [/OPR\/|Opera/, 'Opera'],
  [/SamsungBrowser\//, 'Samsung Internet'],
  [/Firefox\/|FxiOS\//, 'Firefox'],
  [/Chrome\/|CriOS\//, 'Chrome'],
  [/Safari\//, 'Safari'],
]

const SYSTEMS: [RegExp, string][] = [
  [/iPhone|iPod/, 'iPhone'],
  [/iPad/, 'iPad'],
  [/Android/, 'Android'],
  [/Windows/, 'Windows'],
  [/CrOS/, 'ChromeOS'],
  [/Macintosh|Mac OS X/, 'macOS'],
  [/Linux/, 'Linux'],
]

/** "Chrome · Windows": con qué nombre sale esta sesión en la lista de dispositivos del perfil. */
export function deviceName(
  userAgent: string = navigator.userAgent,
  touchPoints: number = navigator.maxTouchPoints,
): string {
  const find = (table: [RegExp, string][]) =>
    table.find(([pattern]) => pattern.test(userAgent))?.[1]

  const browser = find(BROWSERS)
  let system = find(SYSTEMS)
  // Un iPad se presenta como un Mac; la pantalla táctil es lo que lo distingue.
  if (system === 'macOS' && touchPoints > 1) system = 'iPad'

  return [browser, system].filter(Boolean).join(' · ') || 'LudoDex Web'
}
