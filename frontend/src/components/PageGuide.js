'use client';

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { useI18n } from '../i18n';

/*
 * Step-by-step guide (driver.js). Each page has its own steps; a page's guide opens by itself the
 * first time the user opens that page. The help button replays this page's guide, or the whole guide
 * from the start: every page the user may open, one after another.
 */

// Steps of the app around the pages (menu, help button, account), shown before the first page guide.
const SHELL_STEPS = [
  { el: '#app-sidebar .side-nav', key: 'menu' },
  { el: '.help-btn', key: 'help' },
  { el: '.sidebar-footer', key: 'account' },
];

const PAGE_STEPS = {
  '/devices': [
    { el: '.device-filter', key: 'devices.filter' },
    { el: '.device-manager .add-btn', key: 'devices.add' },
    { el: '.device-excel-actions', key: 'devices.excel' },
    { el: '.device-manager .table-search', key: 'devices.search' },
    { el: '.device-manager .device-list', key: 'devices.table' },
  ],
  '/device-types': [
    { el: '.device-types-header', key: 'types.add' },
    { el: '.device-types-table', key: 'types.table' },
  ],
  '/decommissioned': [
    { el: '.decommissioned-filter', key: 'decommissioned.filter' },
    { el: '.decommissioned-list .device-list', key: 'decommissioned.table' },
  ],
  '/locations': [
    { el: '.locations-create', key: 'locations.add' },
    { el: '.locations-list', key: 'locations.places' },
  ],
  '/users': [
    { el: '.users-header', key: 'users.add' },
    { el: '.users-filter', key: 'users.filter' },
    { el: '.users-table-wrapper', key: 'users.table' },
    { el: '.roles-manager', key: 'users.roles' },
  ],
};

const FULL_TOUR_KEY = 'guide-full-tour'; // sessionStorage: the whole guide is running
const seenKey = (userId) => `guide-seen:${userId}`;

const readSeen = (userId) => {
  try {
    return JSON.parse(localStorage.getItem(seenKey(userId)) || '[]');
  } catch {
    return [];
  }
};
const markSeen = (userId, page) => {
  try {
    const seen = new Set(readSeen(userId));
    seen.add(page);
    localStorage.setItem(seenKey(userId), JSON.stringify([...seen]));
  } catch {
    // Storage blocked: the guide just opens again next time.
  }
};
const fullTourRunning = () => {
  try {
    return sessionStorage.getItem(FULL_TOUR_KEY) === '1';
  } catch {
    return false;
  }
};
const setFullTour = (on) => {
  try {
    if (on) sessionStorage.setItem(FULL_TOUR_KEY, '1');
    else sessionStorage.removeItem(FULL_TOUR_KEY);
  } catch {
    // ignore
  }
};

/** Waits until the page has drawn its first guided element (data loads first), at most ~3 s. */
const waitForPage = (steps) => new Promise((resolve) => {
  let tries = 0;
  const check = () => {
    if (steps.some((s) => document.querySelector(s.el)) || tries++ > 30) resolve();
    else setTimeout(check, 100);
  };
  check();
});

/**
 * @param {{ userId: number, page: string|null, pages: string[] }} props
 *   page: current section path; pages: every section the user may open, in menu order.
 */
export default function PageGuide({ userId, page, pages }) {
  const { t, dir } = useI18n();
  const router = useRouter();
  const [menuOpen, setMenuOpen] = useState(false);
  const active = useRef(null);

  const run = useCallback(async (withShell) => {
    const pageSteps = PAGE_STEPS[page] || [];
    const all = [...(withShell ? SHELL_STEPS : []), ...pageSteps];
    await waitForPage(all);
    // Only steps whose element is on screen (buttons hidden by the user's role are skipped).
    const steps = all.filter((s) => document.querySelector(s.el)).map((s) => ({
      element: s.el,
      popover: { title: t(`guide.${s.key}.title`), description: t(`guide.${s.key}.text`) },
    }));
    markSeen(userId, page);
    if (withShell) markSeen(userId, 'shell');

    const next = pages[pages.indexOf(page) + 1];
    const goOn = fullTourRunning() && next;
    if (!steps.length) {
      if (goOn) router.push(next);
      else setFullTour(false);
      return;
    }
    let finished = false;
    active.current?.destroy();
    const d = driver({
      steps,
      showProgress: true,
      allowClose: true,
      popoverClass: `page-guide page-guide-${dir}`,
      nextBtnText: t('guide.next'),
      prevBtnText: t('guide.prev'),
      doneBtnText: goOn ? t('guide.nextPage') : t('guide.done'),
      progressText: '{{current}} / {{total}}',
      onNextClick: () => {
        if (d.isLastStep()) {
          finished = true;
          d.destroy();
        } else {
          d.moveNext();
        }
      },
      onDestroyed: () => {
        active.current = null;
        // Closed early: the whole guide stops. Finished: it goes on to the next page.
        if (finished && goOn) router.push(next);
        else setFullTour(false);
      },
    });
    active.current = d;
    d.drive();
  }, [page, pages, userId, t, dir, router]);

  // First visit of a page (or the next page of the whole guide): open its guide by itself.
  useEffect(() => {
    if (!page || !userId) return undefined;
    const seen = readSeen(userId);
    if (!fullTourRunning() && seen.includes(page)) return undefined;
    const timer = setTimeout(() => run(!seen.includes('shell')), 300);
    return () => clearTimeout(timer);
  }, [page, userId, run]);

  useEffect(() => () => active.current?.destroy(), []);

  const startPage = () => {
    setMenuOpen(false);
    setFullTour(false);
    run(false);
  };
  const startAll = () => {
    setMenuOpen(false);
    setFullTour(true);
    try {
      localStorage.setItem(seenKey(userId), '[]');
    } catch {
      // ignore
    }
    if (page === pages[0]) run(true);
    else router.push(pages[0]);
  };

  return (
    <div className="help-menu-wrap">
      <button
        type="button"
        className="help-btn"
        aria-label={t('guide.button')}
        aria-haspopup="menu"
        aria-expanded={menuOpen}
        onClick={() => setMenuOpen((v) => !v)}
      >
        ?
      </button>
      {menuOpen && (
        <div className="help-menu" role="menu">
          <button type="button" role="menuitem" onClick={startPage} disabled={!PAGE_STEPS[page]}>
            {t('guide.thisPage')}
          </button>
          <button type="button" role="menuitem" onClick={startAll}>
            {t('guide.fromStart')}
          </button>
        </div>
      )}
    </div>
  );
}
