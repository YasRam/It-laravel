'use client';

import { useEffect, useState } from 'react';
import { I18nProvider } from '../i18n';
import { AuthProvider } from '../context/AuthContext';

/**
 * The app runs in the browser only: language comes from localStorage and every screen depends on
 * the signed-in user, so nothing useful can be rendered on the server.
 */
export default function Providers({ children }) {
  const [mounted, setMounted] = useState(false);
  useEffect(() => setMounted(true), []);
  if (!mounted) return null;
  return (
    <I18nProvider>
      <AuthProvider>{children}</AuthProvider>
    </I18nProvider>
  );
}
