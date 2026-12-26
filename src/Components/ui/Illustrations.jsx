import React from 'react';

/**
 * Editorial campus illustration used across the public experience. Purely
 * decorative vector artwork (no external assets) with the Eduvia palette.
 */
export const CampusIllustration = ({ className = '' }) => (
  <svg
    className={className}
    viewBox="0 0 560 500"
    role="img"
    aria-label="Illustration of a university campus with a learning path map"
  >
    <defs>
      <linearGradient id="sky" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" stopColor="#F5EDDF" />
        <stop offset="100%" stopColor="#E3EADF" />
      </linearGradient>
      <linearGradient id="tower" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0%" stopColor="#2A6B57" />
        <stop offset="100%" stopColor="#173E32" />
      </linearGradient>
      <linearGradient id="clay" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" stopColor="#D98865" />
        <stop offset="100%" stopColor="#B65F3C" />
      </linearGradient>
      <linearGradient id="ground" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0%" stopColor="#DCE8DE" />
        <stop offset="100%" stopColor="#C9DDD0" />
      </linearGradient>
    </defs>

    <rect x="18" y="18" width="524" height="464" rx="42" fill="url(#sky)" />
    <circle cx="442" cy="108" r="46" fill="#F2DDBF" opacity="0.9" />
    <circle cx="442" cy="108" r="30" fill="#F7E9D4" />

    {/* distant hills */}
    <path d="M18 346c62-58 118-72 178-40 52-42 120-36 170 2 48-18 104-8 176 42v80a42 42 0 0 1-42 42H60a42 42 0 0 1-42-42z" fill="url(#ground)" />

    {/* campus building */}
    <rect x="170" y="206" width="220" height="150" rx="14" fill="#FFFDF8" stroke="#D7CBB9" strokeWidth="3" />
    <rect x="232" y="126" width="96" height="230" rx="12" fill="url(#tower)" />
    <path d="M232 156 280 108l48 48z" fill="#173E32" />
    <rect x="268" y="84" width="24" height="28" rx="6" fill="url(#clay)" />
    <path d="M280 40v46" stroke="#173E32" strokeWidth="3" strokeLinecap="round" />
    <path d="M280 44h22l-8 10 8 10h-22z" fill="#C96F4A" />

    {/* arch windows */}
    <g fill="#DCE8DE">
      <rect x="196" y="232" width="30" height="42" rx="15" />
      <rect x="196" y="288" width="30" height="42" rx="15" />
      <rect x="334" y="232" width="30" height="42" rx="15" />
      <rect x="334" y="288" width="30" height="42" rx="15" />
      <rect x="250" y="176" width="22" height="36" rx="11" fill="#F6ECD5" opacity="0.9" />
      <rect x="288" y="176" width="22" height="36" rx="11" fill="#F6ECD5" opacity="0.9" />
      <rect x="250" y="232" width="22" height="36" rx="11" fill="#F6ECD5" opacity="0.75" />
      <rect x="288" y="232" width="22" height="36" rx="11" fill="#F6ECD5" opacity="0.75" />
    </g>
    <path d="M246 356v-42a34 34 0 0 1 68 0v42z" fill="#C96F4A" />
    <path d="M262 356v-38a18 18 0 0 1 36 0v38z" fill="#F6ECD5" />

    {/* learning path nodes */}
    <path d="M84 300c28-6 46-20 62-46" stroke="#C96F4A" strokeWidth="3" strokeDasharray="6 8" fill="none" strokeLinecap="round" />
    <path d="M402 214c26 10 44 28 58 56" stroke="#2A6B57" strokeWidth="3" strokeDasharray="6 8" fill="none" strokeLinecap="round" />
    <circle cx="80" cy="300" r="18" fill="#173E32" />
    <path d="m72 300 6 6 10-12" stroke="#F6ECD5" strokeWidth="3" fill="none" strokeLinecap="round" strokeLinejoin="round" />
    <circle cx="410" cy="204" r="20" fill="#FFFDF8" stroke="#D7CBB9" strokeWidth="3" />
    <path d="M402 204h16M410 196v16" stroke="#C96F4A" strokeWidth="3" strokeLinecap="round" />
    <circle cx="468" cy="280" r="14" fill="#D3A14A" />
    <path d="m462 280 4 4 7-8" stroke="#173E32" strokeWidth="2.5" fill="none" strokeLinecap="round" strokeLinejoin="round" />

    {/* foreground trees */}
    <g>
      <rect x="96" y="358" width="8" height="34" rx="4" fill="#8B6B4A" />
      <circle cx="100" cy="346" r="26" fill="#3A856E" />
      <circle cx="118" cy="358" r="18" fill="#2A6B57" />
      <rect x="456" y="352" width="8" height="40" rx="4" fill="#8B6B4A" />
      <circle cx="460" cy="338" r="30" fill="#3A856E" />
      <circle cx="438" cy="352" r="18" fill="#2A6B57" />
    </g>

    {/* floating stat card */}
    <g transform="translate(56 78)">
      <rect width="160" height="90" rx="18" fill="#FFFDF8" stroke="#E4DACB" strokeWidth="2" />
      <rect x="16" y="18" width="34" height="34" rx="10" fill="#E4EEE7" />
      <path d="m25 35 7 7 11-13" stroke="#2A6B57" strokeWidth="3" fill="none" strokeLinecap="round" strokeLinejoin="round" />
      <rect x="62" y="22" width="78" height="8" rx="4" fill="#173E32" opacity="0.82" />
      <rect x="62" y="38" width="54" height="7" rx="3.5" fill="#B9C7C0" />
      <rect x="16" y="64" width="128" height="9" rx="4.5" fill="#EDE3D1" />
      <rect x="16" y="64" width="86" height="9" rx="4.5" fill="#C96F4A" />
    </g>
  </svg>
);

export const AuthIllustration = ({ className = '' }) => (
  <svg className={className} viewBox="0 0 460 430" role="img" aria-label="Abstract illustration of books and a learning path">
    <defs>
      <linearGradient id="authBg" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" stopColor="#1F5444" />
        <stop offset="100%" stopColor="#0C261F" />
      </linearGradient>
    </defs>
    <rect width="460" height="430" rx="34" fill="url(#authBg)" />
    <circle cx="372" cy="78" r="92" fill="#C96F4A" opacity="0.28" />
    <circle cx="80" cy="352" r="110" fill="#3A856E" opacity="0.28" />
    <g transform="translate(92 132)">
      <rect x="0" y="150" width="278" height="34" rx="10" fill="#D98865" />
      <rect x="18" y="112" width="242" height="38" rx="10" fill="#F6ECD5" />
      <rect x="36" y="74" width="206" height="38" rx="10" fill="#DCE8DE" />
      <rect x="54" y="36" width="170" height="38" rx="10" fill="#FBF8F1" />
      <path d="M139 36V0" stroke="#F6ECD5" strokeWidth="3" strokeLinecap="round" />
      <path d="M139 4h34l-12 14 12 14h-34z" fill="#C96F4A" />
    </g>
    <path d="M64 96c58 14 84 46 102 96" stroke="#F6ECD5" strokeWidth="2.5" strokeDasharray="5 8" fill="none" strokeLinecap="round" />
    <circle cx="60" cy="94" r="12" fill="#F6ECD5" />
    <circle cx="170" cy="198" r="9" fill="#D3A14A" />
    <circle cx="366" cy="332" r="16" fill="#F6ECD5" />
    <path d="m358 332 6 6 9-11" stroke="#173E32" strokeWidth="3" fill="none" strokeLinecap="round" strokeLinejoin="round" />
  </svg>
);
