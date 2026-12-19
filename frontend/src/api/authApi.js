import { API_URL } from '../constants';
import baseFetch, { apiCall } from './fetchWithAuth';

export async function login(username, password) {
  try {
    const res = await baseFetch(`${API_URL}/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ username, password }),
    });
    if (!res.ok) {
      const err = await res.json();
      throw new Error(err.error || 'Login failed');
    }
    return res.json();
  } catch (e) {
    if (e.message === 'Failed to fetch' || e.name === 'TypeError') {
      throw new Error('Could not reach server. Start the backend: cd backend && php artisan serve');
    }
    throw e;
  }
}

export async function logout() {
  const res = await baseFetch(`${API_URL}/logout`, { method: 'POST' });
  if (!res.ok) throw new Error('Logout failed');
  return res.json();
}

export async function getMe() {
  const res = await baseFetch(`${API_URL}/me`);
  if (!res.ok) throw new Error('Not authenticated');
  const data = await res.json();
  return data;
}

export const changePassword = (currentPassword, newPassword) =>
  apiCall('/change-password', { method: 'POST', body: { current_password: currentPassword, new_password: newPassword } });

export const forgotPassword = (identifier) => apiCall('/forgot-password', { method: 'POST', body: { identifier } });

export const resetPassword = (token, password, email) => apiCall('/reset-password', { method: 'POST', body: { token, password, email } });
