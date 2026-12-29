import './globals.css';
import Providers from './providers';

export const metadata = {
  title: 'Management',
  description: 'IT management: devices, locations, users',
  applicationName: 'Management',
  authors: [{ name: 'Tutela AI Research Labs', url: 'https://tutelalabs.ai/' }],
  creator: 'Tutela AI Research Labs',
  publisher: 'Tutela Laboratories for Applied Artificial Intelligence Research',
};

export default function RootLayout({ children }) {
  return (
    <html lang="en">
      <head>
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />
        {/* eslint-disable-next-line @next/next/no-page-custom-font */}
        <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;500;600;700&display=swap" rel="stylesheet" />
      </head>
      <body>
        <Providers>{children}</Providers>
      </body>
    </html>
  );
}
