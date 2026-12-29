'use client';

import React from 'react';
import { useI18n } from '../i18n';

export const COMPANY = {
  name: 'Tutela AI Research Labs',
  legalName: 'Tutela Laboratories for Applied Artificial Intelligence Research',
  url: 'https://tutelalabs.ai/',
  email: 'support@tutelalabs.com',
};

/** "Developed by Tutela AI Research Labs", linking to the company site. */
export default function CompanyCredit() {
  const { t } = useI18n();
  return (
    <p className="company-credit">
      {t('app.developedBy')}{' '}
      <a href={COMPANY.url} target="_blank" rel="noopener noreferrer">{COMPANY.name}</a>
    </p>
  );
}
