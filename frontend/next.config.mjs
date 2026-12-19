// The browser talks to Next.js only; /api and /sanctum are forwarded to Laravel, so the session
// cookie is first-party and no CORS is needed.
const backend = process.env.BACKEND_URL || 'http://127.0.0.1:8000';

/** @type {import('next').NextConfig} */
const nextConfig = {
  poweredByHeader: false,
  async rewrites() {
    return [
      { source: '/api/:path*', destination: `${backend}/api/:path*` },
      { source: '/sanctum/:path*', destination: `${backend}/sanctum/:path*` },
    ];
  },
};

export default nextConfig;
