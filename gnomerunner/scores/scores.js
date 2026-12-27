/* The score board, on top of the game. scripts/scores.gd calls it. insist() is in web/shell.html.
   With an address in <html data-scores="..."> the board is shared by all players (scores.php). Without one, or when the
   server does not answer, it shows the runs of this browser. */
window.gnomeScores = (() => {
  const ADDRESS = document.documentElement.dataset.scores;
  const STORE = 'gnome-runner-scores'; // The game's first name. Another one would lose the scores that players have.
  const PRIVACY = 'https://www.alach.pl/privacy/#game';
  const SHOWN = 10;
  const PATIENCE = 6000; // Milliseconds to wait for the server.
  const FALL = 1400; // The gnome lies down before the board asks for a name.
  const ORDERS = { score: 'Score', time: 'Time', coins: 'Coins', enemies: 'Kills' };
  const clock = (seconds) => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
  const make = (tag, look = '', text = '') => {
    const part = Object.assign(document.createElement(tag), { className: look });
    if (text) write(part, text);
    return part;
  };
  /** Lettering in two layers: red paint inside the capitals, and the quill's ink over it. See scores.css. */
  const write = (part, text) => {
    part.textContent = text;
    part.dataset.text = text;
  };

  // --- What this browser remembers ---

  let own = { name: '', runs: [] };
  try { own = { ...own, ...JSON.parse(localStorage.getItem(STORE)) }; } catch { /* Not allowed here, or nothing yet. */ }
  const remember = () => { try { localStorage.setItem(STORE, JSON.stringify(own)); } catch { /* Then only until the page closes. */ } };
  function ownBoards() {
    return Object.fromEntries(Object.keys(ORDERS).map((order) =>
      [order, [...own.runs].sort((a, b) => b[order] - a[order] || b.score - a.score).slice(0, SHOWN)]));
  }
  function keep(run) {
    own.runs.push(run);
    const boards = Object.values(ownBoards()).flat();
    own.runs = own.runs.filter((one) => boards.includes(one));
    remember();
  }

  // --- The shared board ---

  /** Asking twice does no harm: the server counts a run only once. What it refuses, it would refuse again. */
  const ask = (message, tries = 2) => insist(() => askOnce(message), tries);
  async function askOnce(message) {
    const response = await fetch(ADDRESS, message ? { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(message), signal: AbortSignal.timeout(PATIENCE) } : { cache: 'no-store', signal: AbortSignal.timeout(PATIENCE) });
    if (!response.ok) throw Object.assign(new Error(`${ADDRESS}: ${response.status}`), { final: response.status < 500 });
    return response.json();
  }
  const getsOn = (run, boards) => Object.keys(ORDERS).some((order) => run[order] > 0
    && (boards[order].length < SHOWN || run[order] > boards[order][SHOWN - 1][order]));

  let ticket = null; // A promise. The server gives one for each run that starts.
  let number = 0; // Of the run, so that a late answer cannot disturb the next one.

  // --- The board ---

  const layer = make('div');
  layer.id = 'scores';
  layer.hidden = true;
  layer.innerHTML = `<div class="paper" role="dialog" aria-modal="true" aria-labelledby="scores-title">
    <h2 id="scores-title" class="ink"></h2><p class="note ink" role="status"></p>
    <form><label class="ink" for="scores-name"></label><input id="scores-name" maxlength="14" autocomplete="nickname" autocapitalize="words"
      spellcheck="false" enterkeyhint="done"><button class="sign"><span class="ink"></span></button></form>
    <div class="list"><table><thead><tr></tr></thead><tbody></tbody></table></div>
    <div class="foot"><button class="sign close" type="button"><span class="ink"></span></button><button class="sign play" type="button"><span class="ink"></span></button></div>
    <a class="privacy ink" href="${PRIVACY}" target="_blank" rel="noopener"></a></div>`;
  const find = (what) => layer.querySelector(what);
  const [title, note, form, name, body, close, play] = ['h2', '.note', 'form', 'input', 'tbody', '.close', '.play'].map(find);
  write(find('label'), 'Your name');
  write(find('form span'), 'Save');
  write(find('.close span'), 'Close');
  write(find('.play span'), 'Play!');
  write(find('.privacy'), 'Privacy policy');
  let order = 'score';
  let boards = null;
  let mine = ''; // The id of the run just saved.
  let run = null; // Waits for a name.
  const heads = Object.entries(ORDERS).map(([key, label]) => {
    const button = make('button', 'ink', label);
    button.type = 'button';
    button.addEventListener('click', () => { order = key; fill(); });
    return [key, button];
  });
  find('thead tr').append(make('th'), Object.assign(make('th', 'name ink', 'Name'), { scope: 'col' }), ...heads.map(([, button]) => {
    const head = make('th');
    head.scope = 'col';
    head.append(button);
    return head;
  }));

  function fill() {
    for (const [key, button] of heads) button.parentElement.ariaSort = key === order ? 'descending' : 'none';
    const rows = boards ? boards[order] : [];
    body.replaceChildren(...rows.map((one, place) => {
      const row = make('tr', one.id === mine ? 'mine' : '');
      row.append(make('td', 'ink', String(place + 1)), make('td', 'name ink', one.name),
        ...Object.keys(ORDERS).map((key) => make('td', `ink${key === order ? ' chosen' : ''}`, key === 'time' ? clock(one.time) : String(one[key]))));
      return row;
    }));
  }
  function say(text) {
    write(note, text);
    note.hidden = !text;
  }
  /** The red paint only fits the letters of its own two fonts. */
  async function paint() {
    try {
      const fonts = await Promise.all(['1em "Gnome Gothic"', '1em "Gnome Gothic Paint"'].map((font) => document.fonts.load(font)));
      layer.classList.toggle('painted', fonts.every((found) => found.length > 0));
    } catch (error) {
      console.warn('A font of the score board is missing.', error);
      layer.classList.remove('painted');
    }
  }
  function show(heading, asking) {
    paint();
    write(title, heading);
    form.hidden = !asking;
    layer.classList.toggle('asking', asking);
    fill();
    if (layer.hidden) {
      layer.hidden = false;
      layer.animate?.([{ opacity: 0 }, { opacity: 1 }], 150);
    }
    if (asking) {
      name.value = own.name;
      name.focus({ preventScroll: true });
      name.select();
    } else play.focus({ preventScroll: true });
  }
  function hide(playing) {
    if (layer.hidden) return;
    if (run) keep({ ...run, name: own.name || 'Gnome' }); // Closed without a name: only this browser has it.
    run = null;
    layer.hidden = true;
    document.getElementById('canvas').focus();
    api.onClosed?.(playing);
  }
  const alone = () => say(ADDRESS ? 'The shared board does not answer. These are your own runs.' : 'These are the runs on this device.');

  async function load() {
    if (!ADDRESS) return ownBoards();
    return (await ask()).boards;
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!run) return;
    const button = find('form button');
    const saved = { ...run, name: name.value.trim() || 'Gnome' };
    own.name = saved.name;
    mine = saved.id;
    run = null;
    keep(saved);
    button.disabled = true;
    const here = number;
    let answer = null;
    try {
      if (ADDRESS) answer = await ask({ do: 'save', ticket: await saved.ticket, name: saved.name, time: saved.time, coins: saved.coins, enemies: saved.enemies });
    } catch (error) { console.warn(error); }
    button.disabled = false;
    if (here !== number || layer.hidden) return;
    boards = answer ? answer.boards : ownBoards();
    if (answer) {
      mine = answer.id;
      say(Object.values(boards).flat().some((one) => one.id === mine) ? '' : `${saved.name} has a better run already.`);
    } else alone();
    if (!boards[order].some((one) => one.id === mine)) order = Object.keys(ORDERS).find((key) => boards[key].some((one) => one.id === mine)) || order;
    show('Best runs', false);
    find('.mine')?.scrollIntoView({ block: 'nearest' });
  });
  close.addEventListener('click', () => hide(false));
  play.addEventListener('click', () => hide(true));
  layer.addEventListener('click', (event) => { if (event.target === layer && !run) hide(false); });
  // The game must not hear what happens here.
  for (const kind of ['keydown', 'keyup', 'keypress', 'mousedown', 'mouseup', 'pointerdown', 'pointerup', 'touchstart', 'touchmove', 'touchend', 'wheel']) {
    layer.addEventListener(kind, (event) => {
      event.stopPropagation();
      if (kind !== 'keydown') return;
      if (event.key === 'Escape') hide(false);
      if (event.key === 'Tab') { // Stays on the board.
        const stops = [...layer.querySelectorAll('button, input, a')].filter((one) => one.offsetParent && !one.disabled);
        const next = stops.indexOf(document.activeElement) + (event.shiftKey ? -1 : 1);
        event.preventDefault();
        stops[(next + stops.length) % stops.length].focus();
      }
    }, { passive: true });
  }
  if (document.body) document.body.append(layer); // This script came late.
  else document.addEventListener('DOMContentLoaded', () => document.body.append(layer));

  /** Browsers do not ask twice for the pictures and fonts of a style. So they are fetched before the board needs them. */
  let dressed = false;
  function dress() {
    if (dressed) return;
    dressed = true;
    for (const file of ['ink.ttf', 'paint.ttf', 'panel.webp', 'sign.webp']) {
      insist(async () => {
        const response = await fetch(`scores/${file}`);
        if (!response.ok) throw new Error(`${file}: ${response.status}`);
        await response.arrayBuffer();
      }).catch(console.warn);
    }
  }

  const api = {
    onClosed: null, // Set by the game.
    begin() {
      number += 1;
      dress();
      ticket = ADDRESS ? ask({ do: 'begin' }, 4).then((answer) => answer.ticket) : null;
      ticket?.catch(() => {}); // Heard when the run is saved.
    },
    async finish(time, coins, enemies) {
      const here = number;
      const done = { id: `own-${Date.now()}`, score: time + coins + 5 * enemies, time, coins, enemies };
      const [found] = await Promise.all([load().catch(() => null), new Promise((resolve) => setTimeout(resolve, FALL))]);
      if (here !== number || !layer.hidden) return; // The player runs again already.
      if (!getsOn(done, found || ownBoards())) {
        keep({ ...done, name: own.name || 'Gnome' });
        return;
      }
      boards = found || ownBoards();
      run = { ...done, ticket };
      mine = '';
      say(found ? (ADDRESS ? 'Everyone can see the name you write here.' : '') : 'The shared board does not answer. Your run stays on this device.');
      show(`${done.score} points: on the board!`, true);
    },
    async open() {
      dress();
      mine = '';
      boards = null;
      say('One moment');
      show('Best runs', false);
      try {
        boards = await load();
        if (ADDRESS) say(boards.score.length ? '' : 'Nobody is here yet. Be the first!');
        else alone();
      } catch (error) {
        console.warn(error);
        boards = ownBoards();
        alone();
      }
      fill();
    },
  };
  return api;
})();
