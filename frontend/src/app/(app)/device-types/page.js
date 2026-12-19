'use client';

import DeviceTypesManager from '../../../components/DeviceTypesManager';
import { useShell } from '../../../components/AppShell';

export default function DeviceTypesPage() {
  const { onError } = useShell();
  return (
    <div className="device-types-page">
      <DeviceTypesManager onError={onError} />
    </div>
  );
}
