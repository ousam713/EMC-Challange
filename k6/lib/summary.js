/**
 * handleSummary factory: keeps the default k6 summary readable on stdout and
 * also writes a machine-readable JSON snapshot under k6/logs/ for comparison
 * between runs.
 */
export function makeHandleSummary(baseName) {
  return function handleSummary(data) {
    return {
      [`k6/logs/${baseName}.summary.json`]: JSON.stringify(data, null, 2),
      stdout: formatSummary(data),
    };
  };
}

function metricValues(data, name) {
  const metric = (data.metrics || {})[name];
  return (metric && metric.values) || {};
}

function formatSummary(data) {
  const checks = metricValues(data, 'checks');
  const failed = metricValues(data, 'http_req_failed');
  const duration = metricValues(data, 'http_req_duration');
  const iterations = metricValues(data, 'iterations');

  const pct = (value) => `${((value || 0) * 100).toFixed(2)}%`;
  const ms = (value) => `${(value || 0).toFixed(0)}ms`;

  const lines = [
    '',
    '  SUMMARY',
    `  checks.............: ${pct(checks.rate)}`,
    `  http_req_failed....: ${pct(failed.rate)}`,
    `  http_req_duration..: p(95)=${ms(duration['p(95)'])} p(99)=${ms(duration['p(99)'])}`,
    `  iterations.........: ${iterations.count || 0}`,
    '',
  ];

  return lines.join('\n');
}
