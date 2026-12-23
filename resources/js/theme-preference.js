const allowedThemes = new Set(['light', 'dark', 'hive']);

export const isAllowedTheme = (theme) => allowedThemes.has(theme);
