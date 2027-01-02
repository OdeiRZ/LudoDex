/** Para comparar lo que se escribe en un buscador: sin mayúsculas ni acentos ("senor" = "Señor"). */
export function searchText(value: string): string {
  return value
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
    .trim()
}
