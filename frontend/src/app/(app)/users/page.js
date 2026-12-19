'use client';

import UsersManager from '../../../components/UsersManager';
import { useShell } from '../../../components/AppShell';

export default function UsersPage() {
  const { onError } = useShell();
  return (
    <div className="users-page">
      <UsersManager onError={onError} />
    </div>
  );
}
