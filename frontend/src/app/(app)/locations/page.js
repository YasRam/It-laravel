'use client';

import LocationsManager from '../../../components/LocationsManager';
import { useShell } from '../../../components/AppShell';

export default function LocationsPage() {
  const { onError } = useShell();
  return (
    <div className="locations-page">
      <LocationsManager onError={onError} />
    </div>
  );
}
