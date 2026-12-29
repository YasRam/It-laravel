'use client';

import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { useAuth } from '../context/AuthContext';
import { useI18n } from '../i18n';
import LanguageSwitcher from './LanguageSwitcher';
import NavIcon from './NavIcon';
import ErrorAlert from './ErrorAlert';
import LoadingState from './LoadingState';
import ChangePassword from './ChangePassword';
import Toast from './Toast';
import PageGuide from './PageGuide';
import CompanyCredit from './CompanyCredit';

// Sections of the app. `allowed` only hides links and pages; the API checks every request.
export const SECTIONS = [
  { path: '/devices', label: 'nav.devices', icon: 'devices', group: 'assets', allowed: ({ can }) => can('devices.view') },
  { path: '/device-types', label: 'nav.deviceTypes', icon: 'types', group: 'assets', allowed: ({ can, isAdmin }) => isAdmin || can('device_types.edit') || can('device_types.create') },
  { path: '/decommissioned', label: 'nav.decommissioned', icon: 'archive', group: 'assets', allowed: ({ can }) => can('devices.view') },
  { path: '/locations', label: 'nav.locations', icon: 'locations', group: 'places', allowed: ({ can }) => can('locations.view') },
  { path: '/users', label: 'nav.users', icon: 'users', group: 'admin', allowed: ({ isAdmin }) => isAdmin },
];
const GROUPS = ['work', 'assets', 'places', 'admin'];

const ShellContext = createContext({ onError: () => {}, showToast: () => {} });
/** Page helpers: show an error above the page, or a short toast. */
export const useShell = () => useContext(ShellContext);

export default function AppShell({ children }) {
  const auth = useAuth();
  const { user, loading, logout, setUser } = auth;
  const { t } = useI18n();
  const pathname = usePathname();
  const router = useRouter();
  const [menuOpen, setMenuOpen] = useState(false);
  const [showPasswordForm, setShowPasswordForm] = useState(false);
  const [error, setError] = useState(null);
  const [toast, setToast] = useState('');

  const allowedSections = useMemo(() => (user ? SECTIONS.filter((s) => s.allowed(auth)) : []), [user, auth]);
  const current = SECTIONS.find((s) => pathname === s.path || pathname.startsWith(`${s.path}/`));
  const pageAllowed = !current || allowedSections.includes(current);

  useEffect(() => {
    if (!loading && !user) router.replace('/login');
  }, [loading, user, router]);
  // A page the user may not open sends them to the first one they may.
  useEffect(() => {
    if (user && !user.must_change_password && (!current || !pageAllowed)) {
      router.replace(allowedSections[0]?.path || '/login');
    }
  }, [user, current, pageAllowed, allowedSections, router]);
  useEffect(() => { setError(null); setMenuOpen(false); }, [pathname]);

  const showToast = useCallback((text) => setToast(text), []);

  if (loading || !user) return <LoadingState />;

  if (user.must_change_password) {
    return (
      <div className="App">
        <ChangePassword forced onDone={setUser} onLogout={logout} />
      </div>
    );
  }

  if (!allowedSections.length) {
    return (
      <div className="App">
        <div className="login-card">
          <p>{t('error.noAccess')}</p>
          <button type="button" className="btn-secondary" onClick={logout}>{t('app.logout')}</button>
        </div>
      </div>
    );
  }

  const groups = GROUPS
    .map((g) => ({ key: g, items: allowedSections.filter((s) => s.group === g) }))
    .filter((g) => g.items.length);
  const sectionKey = current?.path.slice(1);

  return (
    <ShellContext.Provider value={{ onError: setError, showToast }}>
      <div className="App app-shell" data-section={sectionKey}>
        <aside id="app-sidebar" className={`sidebar${menuOpen ? ' is-open' : ''}`} aria-label={t('nav.label')}>
          <div className="sidebar-brand">
            <span className="brand-mark" aria-hidden="true">M</span>
            <span className="brand-name">{t('app.title')}</span>
          </div>
          <nav className="app-tabs side-nav" aria-label={t('nav.label')}>
            {groups.map((group) => (
              <div key={group.key} className="nav-group" role="group" aria-labelledby={`nav-group-${group.key}`}>
                <div id={`nav-group-${group.key}`} className="nav-group-title">{t(`nav.group.${group.key}`)}</div>
                {group.items.map((item) => (
                  <Link
                    key={item.path}
                    href={item.path}
                    className={`tab-btn ${current === item ? 'active' : ''}`}
                    data-tab={item.path.slice(1)}
                    aria-current={current === item ? 'page' : undefined}
                  >
                    <span className="nav-chip"><NavIcon name={item.icon} /></span>
                    <span className="tab-label">{t(item.label)}</span>
                  </Link>
                ))}
              </div>
            ))}
          </nav>
          <div className="sidebar-footer">
            <div className="sidebar-user">
              <span className={`name-by-role name-role-${user.role || 'user'}`}>{user.full_name || user.username}</span>
              <span className="sidebar-user-meta">
                {t(`role.${user.role || 'user'}`)}
                {user.location?.name && <> · {user.location.name}</>}
              </span>
            </div>
            <LanguageSwitcher />
            <button type="button" className="sidebar-action" onClick={() => { setShowPasswordForm((v) => !v); setMenuOpen(false); }}>
              {t('account.change')}
            </button>
            <button type="button" className="sidebar-action" data-action="logout" onClick={logout}>
              {t('app.logout')}
            </button>
            <CompanyCredit />
          </div>
        </aside>
        {menuOpen && <button type="button" className="sidebar-backdrop" aria-label={t('common.close')} onClick={() => setMenuOpen(false)} />}

        <div className="app-main">
          <header className="topbar">
            <button
              type="button"
              className="menu-toggle"
              aria-label={t('nav.menu')}
              aria-expanded={menuOpen}
              aria-controls="app-sidebar"
              onClick={() => setMenuOpen((v) => !v)}
            >
              <span aria-hidden="true">☰</span>
            </button>
            {current && <span className="topbar-chip" aria-hidden="true"><NavIcon name={current.icon} /></span>}
            <h1 className="topbar-title">{current ? t(current.label) : ''}</h1>
            <PageGuide userId={user.id} page={current && pageAllowed ? current.path : null} pages={allowedSections.map((s) => s.path)} />
          </header>

          <div className="todo-container">
            <ErrorAlert message={error} />
            {showPasswordForm && (
              <ChangePassword
                onDone={(u) => { setUser(u); setShowPasswordForm(false); setToast(t('account.changed')); }}
                onCancel={() => setShowPasswordForm(false)}
              />
            )}
            {current && pageAllowed ? children : <LoadingState />}
          </div>
        </div>
        <Toast message={toast} visible={!!toast} onDismiss={() => setToast('')} />
      </div>
    </ShellContext.Provider>
  );
}
