'use client';

import { useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import Login from '../../components/Login';
import LoadingState from '../../components/LoadingState';
import { useAuth } from '../../context/AuthContext';
import { useI18n } from '../../i18n';

export default function LoginPage() {
  const { user, loading, login } = useAuth();
  const { t } = useI18n();
  const router = useRouter();
  const [error, setError] = useState(null);

  useEffect(() => {
    if (user) router.replace('/');
  }, [user, router]);

  if (loading || user) return <LoadingState />;

  const handleLogin = async (username, password) => {
    try {
      setError(null);
      await login(username, password);
    } catch (err) {
      setError(err.message || t('login.failed'));
    }
  };

  return (
    <div className="App">
      <Login onLogin={handleLogin} error={error} onClearError={() => setError(null)} />
    </div>
  );
}
