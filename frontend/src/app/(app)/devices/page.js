'use client';

import DeviceManager from '../../../components/DeviceManager';
import { useShell } from '../../../components/AppShell';
import { useAuth } from '../../../context/AuthContext';

export default function DevicesPage() {
  const { onError } = useShell();
  const { isAdmin, can } = useAuth();
  return <DeviceManager onError={onError} isAdmin={isAdmin} readOnly={!can('devices.create') && !can('devices.edit')} />;
}
