'use strict';

function lineChart(values, label) {
  const w = 400;
  const h = 150;
  const min = Math.min(...values) - 8;
  const max = Math.max(...values) + 8;
  const pts = values.map((v, i) => {
    const x = 20 + i * ((w - 40) / (values.length - 1));
    const y = 20 + (1 - (v - min) / (max - min)) * 100;
    return `${x},${y}`;
  }).join(' ');

  return `
    <svg viewBox="0 0 ${w} ${h}" width="100%" role="img" aria-label="${esc(label)}">
      <polyline fill="none" stroke="var(--brand)" stroke-width="3" points="${pts}"/>
      <line x1="20" y1="130" x2="380" y2="130" stroke="var(--line)"/>
      <text x="20" y="147" font-size="11" fill="var(--mute)">Week 1</text>
      <text x="335" y="147" font-size="11" fill="var(--mute)">Week ${values.length}</text>
    </svg>`;
}
