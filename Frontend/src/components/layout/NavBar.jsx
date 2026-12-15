import React from 'react';
import { NavLink } from 'react-router-dom';
import { twMerge } from '../../lib/twMerge.js';
import { FOCUS_RING, NAV_ACTIVE } from './headerStyles.js';

const ITEMS = [
  { name: 'Categorías', path: '/' },
  { name: 'Ranking', path: '/ranking' },
];

// Navegación de escritorio. Lo personal va en «Mi Kudos» (`UserMenu`); en el móvil la sustituye `BottomNav`.
const NavBar = () => (
  <nav aria-label="Principal" className="ml-2 hidden shrink-0 items-center gap-0.5 md:flex lg:ml-5">
    {ITEMS.map((item) => (
      <NavLink
        key={item.path}
        to={item.path}
        className={({ isActive }) => twMerge(
          'rounded-sm px-2 py-2 text-small font-medium whitespace-nowrap lg:px-2.5',
          isActive ? NAV_ACTIVE : 'text-ink-muted hover:text-ink',
          FOCUS_RING,
        )}
      >
        {item.name}
      </NavLink>
    ))}
  </nav>
);

export default NavBar;
