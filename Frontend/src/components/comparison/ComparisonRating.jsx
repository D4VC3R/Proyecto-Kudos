import React from 'react';

// Una nota con su nombre delante. Va dentro de un `dl`.
const ComparisonRating = ({ label, value }) => (
  <div className="flex items-baseline gap-1.5">
    <dt className="max-w-40 truncate text-ink-muted">{label}</dt>
    <dd className="font-display text-h3 font-semibold tabular-nums text-stamp">
      {value}<span className="sr-only"> de 100</span>
    </dd>
  </div>
);

export default ComparisonRating;
