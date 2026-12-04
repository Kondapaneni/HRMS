import { createContext, useContext } from 'react';
export const ThemeContext = createContext({
  themePreference: 'system',
  effectiveTheme: 'light',
  setThemePreference: () => {},
});

export const useTheme = () => useContext(ThemeContext);

export default ThemeContext;
