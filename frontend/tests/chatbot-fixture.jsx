// Test-only integration entry. Not part of the production build.
import { StrictMode, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { Home, User } from 'lucide-react';
import { AuthProvider } from '../src/contexts/AuthContext';
import { ThemeProvider } from '../src/contexts/ThemeContext';
import AppShell from '../src/components/AppShell';
import EmployeeChatbot from '../src/components/EmployeeChatbot';
import LandscapeOverlay from '../src/components/LandscapeOverlay';
import '../src/index.css';

const groups = [
  { id: 'home', label: 'Home', icon: Home, path: '/tests/chatbot-fixture.html', exact: true },
  { id: 'profile', label: 'Profile', icon: User, path: '/tests/chatbot-fixture.html?profile=1' },
];
function Fixture() {
  const [count, setCount] = useState(0);
  return <>
    <LandscapeOverlay />
    <AppShell railGroups={groups} bottomNavItems={groups.map(g => ({ ...g, to: g.path }))} hideProfileAvatar>
      <button type="button" data-test="shell-action" onClick={() => setCount(n => n+1)} className="block rounded-lg border p-4">Shell taps: {count}</button>
      <div style={{height: 1800}}>Scrollable fixture content</div>
      <input aria-label="Shell input" />
    </AppShell>
    <EmployeeChatbot />
  </>;
}
const client = new QueryClient({defaultOptions:{queries:{retry:false}}});
createRoot(document.getElementById('root')).render(<StrictMode><QueryClientProvider client={client}><BrowserRouter><AuthProvider><ThemeProvider><Fixture /></ThemeProvider></AuthProvider></BrowserRouter></QueryClientProvider></StrictMode>);
