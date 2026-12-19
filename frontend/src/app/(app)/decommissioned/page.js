'use client';

import DecommissionedDevicesList from '../../../components/DecommissionedDevicesList';
import { useShell } from '../../../components/AppShell';
import { useAuth } from '../../../context/AuthContext';

export default function DecommissionedPage() {
  const { onError } = useShell();
  const { isAdmin } = useAuth();
  return <DecommissionedDevicesList onError={onError} isAdmin={isAdmin} />;
}
