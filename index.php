<?php
/**
 * PornWiz - A Video Aggregator Front-end
 *
 * This file serves as the main entry point for the PornWiz application.
 * It handles session management, user settings, video fetching from an external API,
 * and rendering the main user interface.
 *
 * PHP version 7.4
 *
 * @category Main_Page
 * @package  PornWiz
 * @author   PornWiz <hello@pornwiz.xyz>
 * @license  MIT License
 * @link     https://www.pornwiz.xyz
 */

session_start();

// Define a simple log function for debugging purposes.
function logMessage($message) {
    if (defined('DEBUG') && DEBUG) {
        error_log(date('[Y-m-d H:i:s] ') . $message);
    }
}

// --- START: Session and Settings Management ---

/**
 * Handles incoming POST requests for user settings and actions.
 * This includes age verification, language/country preferences, and the new
 * "watch later" feature.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    logMessage('Processing POST request...');

    // Handle age verification response
    if (isset($_POST['verify'])) {
        if ($_POST['verify'] === 'yes') {
            $_SESSION['verified'] = true;
            logMessage('User verified age.');
        } elseif ($_POST['verify'] === 'no') {
            logMessage('User denied age verification, redirecting...');
            header('Location: https://www.google.com');
            exit;
        }
    }

    // Handle language setting
    if (isset($_POST['language'])) {
        $_SESSION['language'] = htmlspecialchars($_POST['language']);
        logMessage('Language set to: ' . $_SESSION['language']);
    }

    // Handle country setting
    if (isset($_POST['country'])) {
        $_SESSION['country'] = htmlspecialchars($_POST['country']);
        logMessage('Country set to: ' . $_SESSION['country']);
    }

    // Handle video quality setting
    if (isset($_POST['quality'])) {
        $_SESSION['quality'] = htmlspecialchars($_POST['quality']);
        logMessage('Quality set to: ' . $_SESSION['quality']);
    }

    // Handle ads setting (on/off)
    if (isset($_POST['ads'])) {
        $_SESSION['ads'] = $_POST['ads'] === 'on' ? true : false;
        logMessage('Ads setting changed.');
    }

    // Handle clearing all session cookies
    if (isset($_POST['clear_cookies'])) {
        session_destroy();
        setcookie(session_name(), '', time() - 3600, '/');
        logMessage('Cookies and session cleared.');
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }

    // New: Handle adding a video to "watch later" list
    if (isset($_POST['add_to_watch_later']) && isset($_POST['video_id'])) {
        $videoId = htmlspecialchars($_POST['video_id']);
        if (!isset($_SESSION['watch_later'])) {
            $_SESSION['watch_later'] = [];
            logMessage('Watch later session array created.');
        }
        if (!in_array($videoId, $_SESSION['watch_later'])) {
            $_SESSION['watch_later'][] = $videoId;
            logMessage("Video ID $videoId added to watch later.");
        }
        // Respond to the client to confirm success
        http_response_code(200);
        echo json_encode(['success' => true, 'message' => 'Added to watch later.']);
        exit;
    }
}

// --- END: Session and Settings Management ---

// --- START: Geo-location and Video Fetching ---

// Auto-detect country based on IP
$country = $_SESSION['country'] ?? 'United States of America';
try {
    $ch = curl_init('https://ipapi.co/json');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $ipData = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if ($ipData && isset($ipData['country_name'])) {
        $country = $ipData['country_name'];
        $_SESSION['country'] = $country;
        logMessage('Country detected as: ' . $country);
    }
} catch (Exception $e) {
    logMessage('IP lookup failed: ' . $e->getMessage());
    // Fallback to default
}

/**
 * Fetches videos from the Eporner API using a proxy.
 *
 * @param string $query The search query (e.g., 'trending', 'anal').
 * @param int    $page  The page number to fetch.
 *
 * @return array|null Decoded JSON response or null on failure.
 */
function fetchVideos($query = 'trending', $page = 1) {
    $perPage = 30; // Videos per page
    $apiUrl = "https://www.eporner.com/api/v2/video/search/?query=" . urlencode($query) . "&page=$page&format=json&order=top-weekly&per_page=$perPage";
    $proxiedUrl = "https://api.pornwiz.xyz/?url=" . urlencode($apiUrl);

    logMessage('Fetching videos from URL: ' . $proxiedUrl);

    $ch = curl_init($proxiedUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode !== 200) {
        logMessage("API fetch failed with HTTP code $httpCode: $curlError");
        return ['error' => true, 'message' => 'API request failed.'];
    }

    $data = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        logMessage('JSON decode error: ' . json_last_error_msg());
        return ['error' => true, 'message' => 'Failed to decode API response.'];
    }

    logMessage('Successfully fetched ' . count($data['videos']) . ' videos.');
    return $data;
}

$query = $_GET['query'] ?? 'trending';
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$videos = fetchVideos($query, $page);

// --- END: Geo-location and Video Fetching ---
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>PornWiz â€” Your Mini Pornhub</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="A sleek, modern UI for video aggregation, featuring customizable settings and a user-friendly interface.">

  <script src="https://unpkg.com/lucide@latest"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <style>
    /* -------------------- Root Variables & Basic Styles -------------------- */
    :root{
      --bg: #0b0a0d;
      --bg-soft: #121015;
      --bg-elev: #16131b;
      --card: #1a1621;
      --text: #f5f5f7;
      --muted: #c9c6d1;
      --line: #2a2632;
      --accent-red: #ff2445;
      --accent-pink: #ff6ad5;
      --accent-blue: #00bfff;
      --chip-bg: rgba(255,255,255,0.06);
      --chip-br: rgba(0,191,255,0.35);
      --shadow-1: 0 10px 30px rgba(255,36,69,0.15), 0 6px 15px rgba(255,106,213,0.12);
      --shadow-2: 0 18px 40px rgba(0,191,255,0.12);
      --radius-lg: 16px;
      --radius-md: 12px;
      --radius-sm: 10px;
      --transition-fast: 160ms cubic-bezier(.2,.8,.2,1);
      --transition-med: 250ms cubic-bezier(.2,.8,.2,1);
    }
    *, *::before, *::after { box-sizing: border-box }
    html, body { height: 100%; margin: 0; }
    body{
      font-family: 'Quicksand', system-ui, -apple-system, Segoe UI, Roboto, "Helvetica Neue", Arial, "Noto Sans", "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", sans-serif;
      color: var(--text);
      background:
        radial-gradient(1200px 500px at 10% -10%, rgba(255,36,69,0.07), transparent 50%),
        radial-gradient(900px 400px at 90% 10%, rgba(255,106,213,0.07), transparent 50%),
        radial-gradient(800px 350px at 50% -20%, rgba(0,191,255,0.06), transparent 55%),
        var(--bg);
    }
    a { color: inherit; text-decoration: none }
    button { font: inherit; cursor: pointer; border: none; background: none; }
    .container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 0 20px;
    }

    /* -------------------- Topbar Section -------------------- */
    .topbar{
      position: sticky; top: 0; z-index: 50;
      backdrop-filter: saturate(120%) blur(8px);
      background: linear-gradient(180deg, rgba(11,10,13,0.9), rgba(11,10,13,0.65));
      border-bottom: 1px solid var(--line);
    }
    .topbar-inner{
      max-width: 1400px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: 1fr minmax(320px, 720px) 1fr;
      gap: 16px;
      align-items: center;
      padding: 12px 20px;
    }
    .brand{ display: flex; align-items: center; gap: 14px; }
    .icon-button{
      height: 40px; width: 40px; border-radius: 50%;
      display: grid; place-items: center;
      background: var(--chip-bg);
      border: 1px solid var(--line);
      color: var(--text);
      transition: transform var(--transition-fast), border-color var(--transition-fast), background var(--transition-fast);
    }
    .icon-button:hover{ transform: translateY(-1px); border-color: rgba(255,255,255,0.18) }
    .icon-button:active{ transform: translateY(0) scale(.98) }
    .logo-word{
      font-weight: 900; letter-spacing: 0.2px; font-size: 1.3rem; line-height: 1;
      display: inline-flex; align-items: center; gap: 10px;
      white-space: nowrap;
      background: linear-gradient(92deg, var(--accent-red), var(--accent-pink) 48%, var(--accent-blue));
      -webkit-background-clip: text; background-clip: text; color: transparent;
      text-shadow: 0 0 24px rgba(255,36,69,0.25), 0 0 24px rgba(255,106,213,0.15);
    }

    /* -------------------- Search Bar -------------------- */
    .search{ display: grid; grid-template-columns: 1fr auto auto; gap: 10px; align-items: center; }
    .search-field{
      position: relative; display: flex; align-items: center; overflow: hidden;
      background: var(--bg-elev);
      border: 1px solid var(--line);
      border-radius: 999px;
      box-shadow: inset 0 0 0 1px rgba(255,255,255,0.02);
      transition: border-color var(--transition-med), box-shadow var(--transition-med);
    }
    .search-field:focus-within{
      border-color: rgba(0,191,255,0.45);
      box-shadow: 0 0 0 8px rgba(0,191,255,0.09), 0 0 0 2px rgba(0,191,255,0.3) inset;
    }
    .search-field .left{ padding-left: 14px; display: grid; place-items: center; color: var(--muted); }
    .search-input{
      flex: 1;
      background: transparent; border: 0; outline: 0; color: var(--text);
      padding: 12px 10px 12px 6px; font-size: 0.98rem; min-width: 0;
    }
    .ghost-type{
      position: absolute; left: 44px; right: 120px; pointer-events: none;
      top: 50%; transform: translateY(-50%);
      color: rgba(255,255,255,0.35);
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
      display: flex; align-items: center; gap: 4px;
    }
    .ghost-caret{
      width: 1px; height: 1.2em; background: rgba(255,255,255,0.5); display: inline-block;
      animation: blink 1s step-end infinite;
    }
    @keyframes blink { 50% { opacity: 0 } }
    .search-actions{ display: flex; gap: 10px; }
    .cta{
      display: inline-flex; align-items: center; gap: 10px;
      border-radius: 999px; padding: 10px 14px;
      border: 1px solid var(--line);
      background: linear-gradient(180deg, rgba(255,36,69,0.07), rgba(255,36,69,0.03));
      color: var(--text);
      transition: transform var(--transition-fast), box-shadow var(--transition-fast), border-color var(--transition-fast), background var(--transition-fast);
    }
    .cta:hover{ transform: translateY(-1px); box-shadow: var(--shadow-1); border-color: rgba(255,36,69,0.35) }
    .cta.blue{
      background: linear-gradient(180deg, rgba(0,191,255,0.12), rgba(0,191,255,0.04));
      border-color: var(--chip-br);
      color: var(--accent-blue);
    }
    .cta.blue:hover{ box-shadow: var(--shadow-2) }
    .right-actions{ display: flex; align-items: center; gap: 8px; justify-content: flex-end; }

    /* -------------------- Main Layout & Sidebar -------------------- */
    .wrap{ max-width: 1400px; margin: 0 auto; display: grid; grid-template-columns: 240px 1fr; gap: 20px; padding: 16px 20px 40px; }
    .sidebar{
      position: sticky; top: 68px; align-self: start;
      background: linear-gradient(180deg, rgba(0,191,255,0.02), rgba(255,36,69,0.02));
      border: 1px solid var(--line);
      border-radius: var(--radius-lg);
      overflow: hidden;
    }
    .side-section{ padding: 10px }
    .side-item{
      display: flex; align-items: center; gap: 12px;
      padding: 10px 12px; border-radius: 10px; cursor: pointer;
      color: var(--muted);
      transition: background var(--transition-fast), color var(--transition-fast), transform var(--transition-fast);
      animation: slide-in 0.3s ease-out;
    }
    @keyframes slide-in {
      from { opacity: 0; transform: translateX(-10px); }
      to { opacity: 1; transform: translateX(0); }
    }
    .side-item:hover{ background: rgba(255,255,255,0.04); color: var(--text); transform: translateX(2px) }
    .side-item.active{ color: var(--accent-blue); background: rgba(0,191,255,0.06); border: 1px solid var(--chip-br) }

    /* -------------------- Filter Bar -------------------- */
    .filters{
      position: sticky; top: 68px; z-index: 40;
      background: linear-gradient(180deg, rgba(11,10,13,0.85), rgba(11,10,13,0.4));
      backdrop-filter: blur(6px);
      border-bottom: 1px solid var(--line);
    }
    .filter-inner{
      max-width: 1400px; margin: 0 auto;
      display: flex; gap: 8px; align-items: center;
      padding: 10px 20px; overflow-x: auto; scrollbar-width: thin;
    }
    .chip{
      flex: 0 0 auto;
      padding: 8px 12px; border-radius: 999px; font-size: .88rem;
      border: 1px solid var(--chip-br);
      color: var(--accent-blue);
      background: linear-gradient(180deg, rgba(0,191,255,0.12), rgba(0,191,255,0.03));
      transition: transform var(--transition-fast), background var(--transition-fast), color var(--transition-fast), box-shadow var(--transition-fast);
      display: inline-flex; align-items: center; gap: 8px;
    }
    .chip:hover{ transform: translateY(-2px); box-shadow: var(--shadow-2) }
    .chip.active{
      background: linear-gradient(90deg, rgba(255,36,69,0.18), rgba(255,106,213,0.14), rgba(0,191,255,0.18));
      color: var(--text);
      border-color: rgba(255,255,255,0.25);
      box-shadow: var(--shadow-1);
    }

    /* -------------------- Video Grid & Cards -------------------- */
    .grid{
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 20px;
      margin-top: 16px;
    }
    .card{
      background: linear-gradient(180deg, var(--card), rgba(26,22,33,0.7));
      border: 1px solid var(--line);
      border-radius: var(--radius-lg);
      overflow: hidden;
      transition: transform var(--transition-med), box-shadow var(--transition-med), border-color var(--transition-med);
      animation: rise-in .6s cubic-bezier(.2,.8,.2,1) both;
    }
    .card:hover{
      transform: translateY(-6px);
      border-color: rgba(255,255,255,0.16);
      box-shadow: var(--shadow-1);
    }
    @keyframes rise-in{
      from{ transform: translateY(8px); opacity: 0 }
      to{ transform: translateY(0); opacity: 1 }
    }
    .thumb{
      position: relative; aspect-ratio: 16/9; overflow: hidden; background: #0f0d13;
      border-bottom: 1px solid var(--line);
    }
    .thumb img{
      width: 100%; height: 100%; object-fit: cover; display: block; opacity: 0; transform: scale(1.02);
      transition: opacity .4s ease, transform .5s ease;
    }
    .thumb img.loaded{ opacity: 1; transform: scale(1) }
    .thumb::after{
      content: ""; position: absolute; inset: 0;
      background: linear-gradient(180deg, transparent, rgba(0,0,0,0.3));
      pointer-events: none;
    }
    .thumb .badge{
      position: absolute; right: 10px; bottom: 10px;
      font-size: .78rem; font-weight: 700; letter-spacing: .2px;
      padding: 4px 8px; border-radius: 6px;
      color: #0b0a0d;
      background: linear-gradient(180deg, rgba(0,191,255,0.95), rgba(0,191,255,0.85));
      border: 1px solid rgba(0,0,0,0.2);
    }
    .thumb .fallback-overlay{
      position: absolute; inset: 0; display: none; align-items: center; justify-content: center; gap: 8px; color: var(--muted);
      background: radial-gradient(80% 80% at 50% 50%, rgba(255,36,69,0.12), rgba(0,0,0,0.2));
    }
    .thumb.fallback .fallback-overlay{ display: flex }
    .info{ display: grid; grid-template-columns: auto 1fr auto; gap: 12px; padding: 12px; }
    .avatar-wrap{
      width: 42px; height: 42px; border-radius: 50%;
      overflow: hidden; border: 1px solid var(--line);
      background: radial-gradient(100% 100% at 30% 30%, rgba(255,36,69,0.28), rgba(0,191,255,0.18));
      flex: 0 0 auto;
    }
    .avatar-wrap img{ width: 100%; height: 100%; object-fit: cover; display: block; opacity: 0; transition: opacity .35s ease; }
    .avatar-wrap img.loaded{ opacity: 1 }
    .title{ font-weight: 700; line-height: 1.25; font-size: .98rem; margin-top: 2px; }
    .meta{ color: var(--muted); font-size: .82rem; margin-top: 6px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .dot{ width: 4px; height: 4px; border-radius: 50%; background: rgba(255,255,255,0.28); display: inline-block }
    .more{ position: relative; align-self: start; color: var(--muted); }
    .more .icon-button{ background: transparent }
    .more-menu {
        position: absolute; top: 100%; right: 0;
        background: var(--bg-elev);
        border: 1px solid var(--line);
        border-radius: var(--radius-sm);
        padding: 8px;
        box-shadow: var(--shadow-1);
        display: none;
        z-index: 10;
        min-width: 150px;
        transform: translateY(8px);
        opacity: 0;
        transition: transform 0.2s ease, opacity 0.2s ease;
    }
    .more-menu.open {
        display: block;
        transform: translateY(0);
        opacity: 1;
    }
    .more-menu-item {
        display: flex; align-items: center; gap: 10px;
        padding: 8px 12px;
        border-radius: 8px;
        cursor: pointer;
        transition: background var(--transition-fast);
    }
    .more-menu-item:hover { background: rgba(255,255,255,0.06); }
    .more-menu-item.disabled { color: var(--line); cursor: not-allowed; }

    /* -------------------- Pagination Section -------------------- */
    .pagination {
        display: flex;
        justify-content: center;
        gap: 8px;
        margin-top: 40px;
    }
    .pagination-link {
        padding: 10px 16px;
        border-radius: 999px;
        border: 1px solid var(--line);
        background: var(--bg-elev);
        color: var(--muted);
        transition: all var(--transition-fast);
        min-width: 44px;
        text-align: center;
    }
    .pagination-link:hover {
        background: var(--card);
        color: var(--text);
    }
    .pagination-link.active {
        background: var(--accent-blue);
        color: var(--bg);
        border-color: var(--accent-blue);
        font-weight: 700;
        cursor: default;
    }

    /* -------------------- Modal Window -------------------- */
    .modal{
      position: fixed; inset: 0; z-index: 100;
      background: rgba(0,0,0,0.5);
      backdrop-filter: blur(5px);
      display: none; align-items: center; justify-content: center;
    }
    .modal-inner{
      background: var(--bg-elev); padding: 20px; border-radius: var(--radius-lg);
      max-width: 500px; width: 90%; color: var(--text);
      border: 1px solid var(--line);
    }
    .modal h2 { margin-top: 0; }
    .modal label { display: block; margin-top: 15px; margin-bottom: 5px; color: var(--muted); }
    .modal select, .modal input[type="text"] {
        width: 100%; margin-bottom: 10px; padding: 10px;
        background: var(--bg-soft); border: 1px solid var(--line);
        color: var(--text); border-radius: var(--radius-sm);
    }
    .modal input[type="checkbox"] {
        margin-right: 8px;
    }
    .modal .modal-actions {
        display: flex; justify-content: space-between; margin-top: 20px;
    }
    .modal button {
        padding: 10px 18px; border-radius: 999px; font-weight: 600;
        transition: background var(--transition-fast), color var(--transition-fast);
    }
    .modal button[type="submit"] {
        background: var(--accent-blue); color: var(--bg);
    }
    .modal button[type="submit"]:hover { background: rgba(0,191,255,0.8); }
    .modal button[name="clear_cookies"] {
        background: transparent; color: var(--accent-red); border: 1px solid var(--line);
    }
    .modal button[name="clear_cookies"]:hover { background: rgba(255,36,69,0.1); }
    .modal #closeSettings {
        background: var(--line); color: var(--text);
    }
    .modal #closeSettings:hover { background: var(--muted); }

    /* -------------------- Responsive Design -------------------- */
    @media (max-width: 1200px){
      .grid{ grid-template-columns: repeat(3, 1fr) }
      .wrap{ grid-template-columns: 220px 1fr }
    }
    @media (max-width: 960px){
      .topbar-inner{ grid-template-columns: auto 1fr auto }
      .wrap{ grid-template-columns: 1fr }
      .sidebar{ position: static; order: 3 }
      .grid{ grid-template-columns: repeat(2, 1fr) }
    }
    @media (max-width: 680px){
      .search{ grid-template-columns: 1fr auto }
      .search-actions{ display: none }
      .grid{ grid-template-columns: 1fr }
      .topbar-inner{ gap: 10px; padding: 10px 12px }
      .filter-inner{ padding: 8px 12px }
    }

    /* -------------------- Animations & Scrollbar -------------------- */
    .glint{ position: relative; overflow: hidden; }
    .glint::before{
      content:""; position: absolute; top: -120%; left: -40%;
      width: 50%; height: 300%;
      transform: rotate(25deg);
      background: linear-gradient( to right, rgba(255,255,255,0), rgba(255,255,255,0.18), rgba(255,255,255,0) );
      opacity: 0; pointer-events: none;
    }
    .glint:hover::before{ animation: sweep 1s ease; }
    @keyframes sweep{
      0%{ opacity: 0; transform: translateX(-20%) rotate(25deg) }
      50%{ opacity: 1 }
      100%{ opacity: 0; transform: translateX(220%) rotate(25deg) }
    }
    ::-webkit-scrollbar{ height: 8px; width: 10px }
    ::-webkit-scrollbar-track{ background: transparent }
    ::-webkit-scrollbar-thumb{
      background: linear-gradient(180deg, rgba(255,36,69,0.25), rgba(255,106,213,0.25), rgba(0,191,255,0.25));
      border-radius: 999px;
    }
    ::-webkit-scrollbar-thumb:hover{
      background: linear-gradient(180deg, rgba(255,36,69,0.35), rgba(255,106,213,0.35), rgba(0,191,255,0.35));
    }
  </style>
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <button class="icon-button" id="toggleSidebar" title="Toggle sidebar" aria-label="Toggle sidebar">
          <i data-lucide="menu"></i>
        </button>
        <div>
          <span class="logo-word">PornWiz</span>
        </div>
      </div>

      <div class="search">
        <div class="search-field glint" role="search" aria-label="Search videos">
          <span class="left"><i data-lucide="search"></i></span>
          <input id="searchInput" class="search-input" type="text" autocomplete="off" spellcheck="false" aria-label="Search" placeholder="" value="<?php echo htmlspecialchars($query); ?>" />
          <div id="typedGhost" class="ghost-type" aria-hidden="true">
            <span id="typedText">desi</span><span class="ghost-caret"></span>
          </div>
          <button class="cta" id="searchBtn" aria-label="Search">
            <i data-lucide="search"></i> Search
          </button>
        </div>
        <div class="search-actions">
          <button class="cta glint" id="voiceSearch" title="Voice search"><i data-lucide="mic"></i></button>
          <button class="cta blue glint" id="openFilters" title="Open filters"><i data-lucide="filter"></i> Filters</button>
        </div>
      </div>

      <div class="right-actions">
        <button class="icon-button" title="Create"><i data-lucide="video"></i></button>
        <button class="icon-button" id="settingsBtnTop" title="Settings"><i data-lucide="settings"></i></button>
      </div>
    </div>
  </header>

  <div class="filters" id="filtersBar">
    <div class="filter-inner">
      <button class="chip <?php echo $query === 'trending' ? 'active' : ''; ?>" data-query="trending"><i data-lucide="flame"></i> Trending</button>
      <button class="chip <?php echo $query === 'newest' ? 'active' : ''; ?>" data-query="newest"><i data-lucide="sparkles"></i> Newest</button>
      <button class="chip <?php echo $query === 'top rated' ? 'active' : ''; ?>" data-query="top rated"><i data-lucide="star"></i> Top Rated</button>
      <button class="chip <?php echo $query === 'amateur' ? 'active' : ''; ?>" data-query="amateur"><i data-lucide="user"></i> Amateur</button>
      <button class="chip <?php echo $query === 'anal' ? 'active' : ''; ?>" data-query="anal">Anal</button>
      <button class="chip <?php echo $query === 'asian' ? 'active' : ''; ?>" data-query="asian">Asian</button>
      <button class="chip <?php echo $query === 'big ass' ? 'active' : ''; ?>" data-query="big ass">Big Ass</button>
      <button class="chip <?php echo $query === 'big tits' ? 'active' : ''; ?>" data-query="big tits">Big Tits</button>
      <button class="chip <?php echo $query === 'blonde' ? 'active' : ''; ?>" data-query="blonde">Blonde</button>
      <button class="chip <?php echo $query === 'blowjob' ? 'active' : ''; ?>" data-query="blowjob">Blowjob</button>
      <button class="chip <?php echo $query === 'creampie' ? 'active' : ''; ?>" data-query="creampie">Creampie</button>
      <button class="chip <?php echo $query === 'ebony' ? 'active' : ''; ?>" data-query="ebony">Ebony</button>
      <button class="chip <?php echo $query === 'lesbian' ? 'active' : ''; ?>" data-query="lesbian">Lesbian</button>
      <button class="chip <?php echo $query === 'milf' ? 'active' : ''; ?>" data-query="milf">MILF</button>
      <button class="chip <?php echo $query === 'teen' ? 'active' : ''; ?>" data-query="teen">Teen</button>
      <button class="chip <?php echo $query === 'bbw' ? 'active' : ''; ?>" data-query="bbw">BBW</button>
      <button class="chip <?php echo $query === 'bdsm' ? 'active' : ''; ?>" data-query="bdsm">BDSM</button>
      <button class="chip <?php echo $query === 'cumshot' ? 'active' : ''; ?>" data-query="cumshot">Cumshot</button>
      <button class="chip <?php echo $query === 'gangbang' ? 'active' : ''; ?>" data-query="gangbang">Gangbang</button>
      <button class="chip <?php echo $query === 'hentai' ? 'active' : ''; ?>" data-query="hentai">Hentai</button>
      <button class="chip <?php echo $query === 'interracial' ? 'active' : ''; ?>" data-query="interracial">Interracial</button>
      <button class="chip <?php echo $query === 'latina' ? 'active' : ''; ?>" data-query="latina">Latina</button>
      <button class="chip <?php echo $query === 'pov' ? 'active' : ''; ?>" data-query="pov">POV</button>
      <button class="chip <?php echo $query === 'squirting' ? 'active' : ''; ?>" data-query="squirting">Squirting</button>
      <button class="chip <?php echo $query === 'threesome' ? 'active' : ''; ?>" data-query="threesome">Threesome</button>
      <button id="trendingCountryChip" class="chip"><i data-lucide="globe"></i> Trending in <?php echo htmlspecialchars($country); ?></button>
    </div>
  </div>

  <main class="wrap">
    <aside class="sidebar" id="sidebar">
      <div class="side-section">
        <a href="/" class="side-item active"><i data-lucide="home"></i> Home</a>
        <a href="?query=explore" class="side-item"><i data-lucide="compass"></i> Explore</a>
        <a href="#" class="side-item"><i data-lucide="play-circle"></i> Subscriptions</a>
        <a href="#" class="side-item"><i data-lucide="zap"></i> Switch to Shorts</a>
        <a href="#" class="side-item"><i data-lucide="radio"></i> Live</a>
        <a href="#" class="side-item"><i data-lucide="message-circle"></i> Chat with Paid Girls</a>
        <a href="#" class="side-item"><i data-lucide="edit"></i> Want to be a creator?</a>
      </div>
      <hr style="border:0; border-top:1px solid var(--line); margin: 4px 0">
      <div class="side-section">
        <a href="#" class="side-item"><i data-lucide="history"></i> History</a>
        <a href="#" class="side-item" id="watchLaterBtn"><i data-lucide="clock-4"></i> Watch later</a>
        <a href="?query=featured" class="side-item"><i data-lucide="star"></i> Featured</a>
        <a href="#" class="side-item"><i data-lucide="download"></i> Downloads</a>
      </div>
      <hr style="border:0; border-top:1px solid var(--line); margin: 4px 0">
      <div class="side-section">
        <div class="side-item" id="settingsBtn"><i data-lucide="settings"></i> Settings</div>
        <div class="side-item"><i data-lucide="help-circle"></i> Help</div>
      </div>
    </aside>

    <section aria-label="Video feed" class="grid" id="videoGrid">
      <?php if (isset($videos['videos']) && count($videos['videos']) > 0): ?>
        <?php foreach ($videos['videos'] as $i => $video): ?>
          <?php
            $duration = sprintf("%d:%02d", floor($video['length_sec'] / 60), $video['length_sec'] % 60);
            $title = htmlspecialchars($video['title']);
            $views = number_format($video['views']);
            $added = htmlspecialchars($video['added']);
            $thumb = htmlspecialchars($video['default_thumb']['src']);
            $uploader = htmlspecialchars($video['uploader']['username'] ?? 'Anonymous');
            $videoId = htmlspecialchars($video['id']);
          ?>
          <article class="card" style="animation-delay: <?php echo ($i * 40); ?>ms;">
            <div class="thumb">
              <img loading="lazy" src="<?php echo $thumb; ?>" alt="<?php echo $title; ?>" onerror="this.closest('.thumb').classList.add('fallback')" />
              <div class="fallback-overlay"><i data-lucide="image-off"></i> <span>No preview</span></div>
              <span class="badge"><?php echo $duration; ?></span>
            </div>
            <div class="info">
              <div class="avatar-wrap">
                </div>
              <div>
                <a href="#" class="title"><?php echo $title; ?></a>
                <div class="meta">
                  <a href="#"><span><?php echo $uploader; ?></span></a>
                  <span class="dot"></span>
                  <span><?php echo $views; ?> views</span>
                  <span class="dot"></span>
                  <span><?php echo $added; ?></span>
                </div>
              </div>
              <div class="more">
                <button class="icon-button more-button" data-video-id="<?php echo $videoId; ?>" title="More actions">
                    <i data-lucide="more-vertical"></i>
                </button>
                <div class="more-menu" id="more-menu-<?php echo $videoId; ?>">
                    <div class="more-menu-item add-to-watch-later" data-video-id="<?php echo $videoId; ?>">
                        <i data-lucide="clock-4"></i>
                        <span>Save to watch later</span>
                    </div>
                    <div class="more-menu-item">
                        <i data-lucide="share-2"></i>
                        <span>Share</span>
                    </div>
                    <div class="more-menu-item">
                        <i data-lucide="flag"></i>
                        <span>Report</span>
                    </div>
                </div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      <?php else: ?>
        <p style="padding: 20px;">No results found for "<?php echo htmlspecialchars($query); ?>".</p>
      <?php endif; ?>
    </section>

    <div class="pagination">
      <?php if ($page > 1): ?>
        <a href="?query=<?php echo urlencode($query); ?>&page=<?php echo $page - 1; ?>" class="pagination-link"><i data-lucide="chevron-left"></i> Previous</a>
      <?php endif; ?>
      <span class="pagination-link active"><?php echo $page; ?></span>
      <?php if (isset($videos['videos']) && count($videos['videos']) > 0): // Check if there are results before showing "Next" ?>
          <a href="?query=<?php echo urlencode($query); ?>&page=<?php echo $page + 1; ?>" class="pagination-link">Next <i data-lucide="chevron-right"></i></a>
      <?php endif; ?>
    </div>
  </main>

  <?php if (!isset($_SESSION['verified'])): ?>
  <div class="modal" id="verificationModal" style="display: flex;">
    <div class="modal-inner">
      <h2>Age Verification</h2>
      <p>Are you 18 years or older?</p>
      <form method="post">
        <div class="modal-actions">
            <button type="submit" name="verify" value="no">No</button>
            <button type="submit" name="verify" value="yes">Yes</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <div class="modal" id="settingsModal">
    <div class="modal-inner">
      <h2>Settings</h2>
      <form method="post">
        <label>Language</label>
        <select name="language" id="languageSelect">
          <?php
            $languages = [
              'English', 'Spanish', 'French', 'German', 'Italian', 'Russian', 'Chinese', 'Japanese', 'Korean', 'Arabic', 'Hindi', 'Portuguese', 'Turkish', 'Polish', 'Dutch', 'Swedish', 'Finnish', 'Norwegian', 'Danish', 'Greek', 'Czech', 'Hungarian', 'Thai', 'Vietnamese', 'Indonesian', 'Malay', 'Romanian', 'Ukrainian', 'Bulgarian', 'Serbian', 'Croatian', 'Slovak', 'Slovenian', 'Latvian', 'Lithuanian', 'Estonian', 'Icelandic', 'Filipino', 'Hebrew', 'Persian'
            ];
            foreach ($languages as $lang) {
              $selected = ($_SESSION['language'] ?? 'English') === $lang ? 'selected' : '';
              echo "<option value=\"$lang\" $selected>$lang</option>";
            }
          ?>
        </select>
        <label>Country</label>
        <select name="country" id="countrySelect">
          <?php
            $countries = [
              'ðŸ‡¦ðŸ‡º Australia', 'ðŸ‡¦ðŸ‡¹ Austria', 'ðŸ‡§ðŸ‡· Brazil', 'ðŸ‡¨ðŸ‡¦ Canada', 'ðŸ‡¨ðŸ‡³ China', 'ðŸ‡«ðŸ‡· France', 'ðŸ‡©ðŸ‡ª Germany', 'ðŸ‡®ðŸ‡³ India', 'ðŸ‡®ðŸ‡© Indonesia', 'ðŸ‡®ðŸ‡¹ Italy', 'ðŸ‡¯ðŸ‡µ Japan', 'ðŸ‡²ðŸ‡½ Mexico', 'ðŸ‡³ðŸ‡± Netherlands', 'ðŸ‡µðŸ‡± Poland', 'ðŸ‡·ðŸ‡º Russia', 'ðŸ‡¸ðŸ‡¦ Saudi Arabia', 'ðŸ‡ªðŸ‡¸ Spain', 'ðŸ‡¸ðŸ‡ª Sweden', 'ðŸ‡¨ðŸ‡­ Switzerland', 'ðŸ‡¬ðŸ‡§ United Kingdom', 'ðŸ‡ºðŸ‡¸ United States of America'
            ];
            foreach ($countries as $c) {
              $countryName = trim(explode(' ', $c, 2)[1]);
              $selected = ($_SESSION['country'] ?? 'United States of America') === $countryName ? 'selected' : '';
              echo "<option value=\"$countryName\" $selected>$c</option>";
            }
          ?>
        </select>
        <label>Quality</label>
        <select name="quality" id="qualitySelect">
          <option value="HD" <?php echo ($_SESSION['quality'] ?? 'HD') === 'HD' ? 'selected' : ''; ?>>HD</option>
          <option value="4K" <?php echo ($_SESSION['quality'] ?? 'HD') === '4K' ? 'selected' : ''; ?>>4K</option>
          <option value="Standard" <?php echo ($_SESSION['quality'] ?? 'HD') === 'Standard' ? 'selected' : ''; ?>>Standard</option>
        </select>
        <label>
          <input type="checkbox" name="ads" id="adsToggle" <?php echo isset($_SESSION['ads']) && $_SESSION['ads'] ? 'checked' : ''; ?>> Ads
        </label>
        <div class="modal-actions">
            <button type="submit" name="clear_cookies">Clear Cookies</button>
            <button type="submit" name="save_settings">Save Settings</button>
            <button type="button" id="closeSettings">Close</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    /* -------------------- JavaScript Functionality -------------------- */

    // Initialize Lucide icons
    document.addEventListener('DOMContentLoaded', () => {
      if (window.lucide) window.lucide.createIcons();
      logMessage('Icons initialized.');
    });

    // Simple logging for debugging
    function logMessage(message) {
        console.log(`[PornWiz JS] ${message}`);
    }

    // Sidebar toggle functionality
    const sidebar = document.getElementById('sidebar');
    const toggleSidebar = document.getElementById('toggleSidebar');
    let sidebarOpen = true;
    function setSidebarState(open){
      sidebarOpen = open;
      if (window.innerWidth <= 960){
        sidebar.style.display = open ? 'block' : 'none';
      } else {
        sidebar.style.display = 'block';
      }
    }
    setSidebarState(true);
    toggleSidebar.addEventListener('click', () => setSidebarState(!sidebarOpen));
    window.addEventListener('resize', () => setSidebarState(sidebarOpen));
    logMessage('Sidebar toggler active.');

    // Filter chips click handler
    document.querySelectorAll('.filters .chip').forEach(chip => {
      chip.addEventListener('click', () => {
        document.querySelectorAll('.filters .chip').forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        const query = chip.dataset.query || chip.textContent.trim().replace('Trending in ', '');
        window.location.href = `?query=${encodeURIComponent(query)}&page=1`;
        logMessage(`Filter chip "${query}" clicked.`);
      });
    });
    document.getElementById('openFilters').addEventListener('click', () => {
      const bar = document.getElementById('filtersBar');
      bar.scrollIntoView({ behavior: 'smooth', block: 'start' });
      bar.animate([{ boxShadow: '0 0 0 0 rgba(0,191,255,0.0)' }, { boxShadow: '0 0 0 12px rgba(0,191,255,0.15)' }, { boxShadow: '0 0 0 0 rgba(0,191,255,0.0)' }], { duration: 700, easing: 'ease-out' });
      logMessage('Open filters button clicked.');
    });

    // Search typed placeholder effect
    const suggestions = [
      'desi', 'hot today', 'milf', 'anal', 'teen', 'bbw', 'bdsm', 'creampie', 'lesbian', 'pov', 'squirting', 'threesome'
    ];
    const typedEl = document.getElementById('typedText');
    const ghost = document.getElementById('typedGhost');
    const input = document.getElementById('searchInput');
    let idx = 0, char = 0, typing = true;
    function tick(){
      const word = suggestions[idx];
      if (typing){
        char++;
        if (char > word.length){
          typing = false;
          setTimeout(tick, 1000);
          return;
        }
      } else {
        char--;
        if (char < 0){
          typing = true; idx = (idx + 1) % suggestions.length; char = 0;
        }
      }
      typedEl.textContent = word.slice(0, Math.max(0, char));
      const pace = typing ? 90 + Math.random()*60 : 60 + Math.random()*40;
      setTimeout(tick, pace);
    }
    tick();
    function syncGhost(){
      ghost.style.display = (document.activeElement === input || input.value.length) ? 'none' : 'flex';
    }
    input.addEventListener('input', syncGhost);
    input.addEventListener('focus', syncGhost);
    input.addEventListener('blur', syncGhost);
    syncGhost();
    logMessage('Search ghost effect active.');

    // Search button functionality
    document.getElementById('searchBtn').addEventListener('click', () => {
      let query = input.value.trim();
      if (!query) query = typedEl.textContent;
      window.location.href = `?query=${encodeURIComponent(query)}&page=1`;
      input.animate([{ boxShadow: '0 0 0 0 rgba(255,36,69,0.0)' }, { boxShadow: '0 0 0 10px rgba(255,36,69,0.12)' }, { boxShadow: '0 0 0 0 rgba(255,36,69,0.0)' }], { duration: 420, easing: 'ease-out' });
      logMessage(`Search button clicked for query: "${query}".`);
    });

    // Voice search functionality
    const voiceSearchBtn = document.getElementById('voiceSearch');
    if ('SpeechRecognition' in window || 'webkitSpeechRecognition' in window) {
      voiceSearchBtn.addEventListener('click', () => {
        const recognition = new (window.SpeechRecognition || window.webkitSpeechRecognition)();
        recognition.lang = '<?php echo $_SESSION['language'] ?? 'en-US'; ?>';
        recognition.interimResults = false;
        recognition.maxAlternatives = 1;
        recognition.start();
        recognition.onresult = (event) => {
          const transcript = event.results[0][0].transcript;
          input.value = transcript;
          window.location.href = `?query=${encodeURIComponent(transcript)}&page=1`;
        };
        recognition.onerror = (event) => logMessage('Voice recognition error: ' + event.error);
        logMessage('Voice search started.');
      });
    } else {
      voiceSearchBtn.style.display = 'none'; // Hide if not supported
      logMessage('Voice recognition not supported by browser.');
    }

    // Settings Modal
    const settingsModal = document.getElementById('settingsModal');
    const settingsBtn = document.getElementById('settingsBtn');
    const settingsBtnTop = document.getElementById('settingsBtnTop');
    const closeSettings = document.getElementById('closeSettings');
    settingsBtn.addEventListener('click', () => { settingsModal.style.display = 'flex'; logMessage('Settings modal opened.'); });
    settingsBtnTop.addEventListener('click', () => { settingsModal.style.display = 'flex'; logMessage('Settings modal opened from topbar.'); });
    closeSettings.addEventListener('click', () => { settingsModal.style.display = 'none'; logMessage('Settings modal closed.'); });

    // "Watch Later" button in sidebar (placeholder for now)
    document.getElementById('watchLaterBtn').addEventListener('click', (e) => {
        e.preventDefault();
        alert('This feature will display your saved videos soon!');
        logMessage('Watch Later sidebar link clicked.');
    });

    // More actions dropdown menu
    document.querySelectorAll('.more-button').forEach(button => {
        button.addEventListener('click', (e) => {
            e.stopPropagation();
            const videoId = e.currentTarget.dataset.videoId;
            const menu = document.getElementById(`more-menu-${videoId}`);
            const isMenuOpen = menu.classList.toggle('open');
            logMessage(`More button clicked for video ID: ${videoId}. Menu is now ${isMenuOpen ? 'open' : 'closed'}.`);
            document.querySelectorAll('.more-menu').forEach(otherMenu => {
                if (otherMenu.id !== `more-menu-${videoId}` && otherMenu.classList.contains('open')) {
                    otherMenu.classList.remove('open');
                }
            });
        });
    });
    document.addEventListener('click', () => {
        document.querySelectorAll('.more-menu').forEach(menu => menu.classList.remove('open'));
    });

    // "Save to Watch Later" functionality via POST request
    document.querySelectorAll('.add-to-watch-later').forEach(item => {
        item.addEventListener('click', (e) => {
            const videoId = e.currentTarget.dataset.videoId;
            logMessage(`Attempting to add video ID ${videoId} to watch later...`);
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `add_to_watch_later=1&video_id=${videoId}`
            }).then(response => {
                if (response.ok) {
                    alert('Video added to "Watch Later"!');
                    logMessage(`Video ID ${videoId} successfully added.`);
                } else {
                    alert('Failed to add video to "Watch Later".');
                    logMessage(`Failed to add video ID ${videoId}.`);
                }
            }).catch(error => {
                console.error('Error adding to watch later:', error);
                alert('An error occurred.');
            });
        });
    });

    // Image loader utility to add 'loaded' class
    document.querySelectorAll('.thumb img').forEach(img => {
      if (img.complete && img.naturalWidth > 0) img.classList.add('loaded');
      else img.addEventListener('load', () => img.classList.add('loaded'));
    });
    logMessage('Image loader active.');
  </script>
</body>
</html>
