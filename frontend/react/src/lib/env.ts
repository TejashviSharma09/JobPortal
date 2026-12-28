// VITE_* values are public at build time; never store credentials here.
export const appName = import.meta.env.VITE_APP_NAME?.trim() || 'JobPortal'
