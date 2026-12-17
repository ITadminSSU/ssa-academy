const headFill = 'bg-[color-mix(in_srgb,var(--muted)_30%,var(--card))]';
const cellFill =
   'bg-card group-hover:bg-[color-mix(in_srgb,var(--primary)_5%,var(--card))] group-data-[state=selected]:bg-[color-mix(in_srgb,var(--primary)_10%,var(--card))]';
const edge = 'border-r border-border shadow-[4px_0_8px_-6px_rgba(22,33,49,0.45)]';
const nameSize = 'w-[9.5rem] min-w-[9.5rem] max-w-[9.5rem] whitespace-normal break-words px-2 md:w-60 md:min-w-60 md:max-w-60 md:px-3';
const leadSize = 'w-10 min-w-10 max-w-10 px-1 md:w-14 md:min-w-14 md:max-w-14';

export const stickyTableClass = 'border-separate border-spacing-0 [&_td]:border-b [&_th]:border-b [&_td]:border-border [&_th]:border-border';

export const stickyDataRowClass = 'group border-b-0';

export const stickyLeadHead = `sticky left-0 z-20 ${leadSize} text-center ${headFill}`;
export const stickyLeadCell = `sticky left-0 z-10 ${leadSize} text-center ${cellFill}`;

export const stickySecondLeadHead = `sticky left-10 z-20 md:left-14 ${leadSize} text-center ${headFill}`;
export const stickySecondLeadCell = `sticky left-10 z-10 md:left-14 ${leadSize} text-center ${cellFill}`;

export const stickyNameHead = `sticky left-0 z-20 ${nameSize} ${edge} ${headFill}`;
export const stickyNameCell = `sticky left-0 z-10 ${nameSize} ${edge} ${cellFill}`;

export const stickyNameAfterOneHead = `sticky left-10 z-20 md:left-14 ${nameSize} ${edge} ${headFill}`;
export const stickyNameAfterOneCell = `sticky left-10 z-10 md:left-14 ${nameSize} ${edge} ${cellFill}`;

export const stickyNameAfterTwoHead = `sticky left-20 z-20 md:left-28 ${nameSize} ${edge} ${headFill}`;
export const stickyNameAfterTwoCell = `sticky left-20 z-10 md:left-28 ${nameSize} ${edge} ${cellFill}`;
