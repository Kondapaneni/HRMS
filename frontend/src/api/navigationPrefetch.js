export function canWarmNavigation(connection, visibility, online) {
  return visibility === 'visible' && online !== false && !connection?.saveData &&
    !['slow-2g', '2g'].includes(connection?.effectiveType);
}
