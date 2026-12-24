<?php
declare(strict_types=1);
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Activity Monitor for LiteLLM</title>
<link rel="stylesheet" href="./assets/style.css?v=051">
<script src="./assets/app.js?v=051" defer></script>
</head>
<body>
<aside>
  <div class="brand"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M3 16h6l4-11 6 22 4-11h6"/></svg><div>Activity Monitor<small>for LiteLLM</small></div></div>
  <nav id="nav" aria-label="Reports"></nav>
  <a class="exit" href="/ui/">LiteLLM Dashboard →</a>
</aside>
<main>
  <header><div id="connection" role="status">Connecting…</div><div class="controls">
    <button id="theme" aria-label="Switch color theme">Theme</button>
    <button id="refresh">Refresh</button>
  </div></header>
  <div class="headline">
    <div><small id="section">MONITOR</small><h1 id="title">Overview</h1></div>
    <div class="controls" id="period">
      <select id="range" aria-label="Date range">
        <option value="today">Today</option><option value="yesterday">Yesterday</option>
        <option value="24h">Last 24 hours</option><option value="7d" selected>Last 7 days</option>
        <option value="30d">Last 30 days</option><option value="90d">Last 90 days</option>
        <option value="custom">Custom dates</option>
      </select>
      <div id="dates" class="controls" hidden>
        <input type="date" id="from" aria-label="From date">
        <input type="date" id="to" aria-label="Through date">
        <button id="apply">Apply</button>
      </div>
    </div>
  </div>
  <div id="hint"></div>
  <div id="profile"></div>
  <div id="metrics"></div>
  <div id="chart"></div>
  <div class="panel" id="panel" hidden>
    <div class="toolbar">
      <h2 id="tableTitle">Results</h2>
      <div class="controls">
        <input type="search" id="search" placeholder="Find in these rows" aria-label="Search loaded rows">
        <button id="export">Export batch</button>
      </div>
    </div>
    <div id="table" tabindex="0"></div>
    <div class="pager">
      <span id="count"></span>
      <div class="controls"><button id="prev">Previous</button><button id="next">Next</button></div>
    </div>
  </div>
  <div id="message" role="alert"></div>
  <footer id="info"></footer>
  <noscript>Enable JavaScript to view reports.</noscript>
</main>
</body>
</html>
