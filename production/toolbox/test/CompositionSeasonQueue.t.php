<?php
namespace toolbox;

/**
 * Les tracés de saison d'un rang de la grille (`ToolboxCompositionSeason.save()`, dans `composition.js`), joués sous
 * node avec le `ajax.js` du cadriciel : un tracé lâché pendant l'enregistrement du précédent part à sa suite. Avant,
 * il tombait sur le verrou d'`Ajax.Query`, posé sur le rang, et se perdait sans rien dire.
 *
 * La page est simulée : le rang porte la saison 1-8 ; le serveur réécrit `data-season` avec la saison qu'il
 * enregistre, comme `CompositionUi::getSeasoned()`, ou la refuse sans rien réécrire.
 *
 * Lancement : dev/test package=toolbox file=CompositionSeasonQueue
 */
class CompositionSeasonQueueTest extends \Test {

	/** Le second tracé part après le premier, et part de lui. */
	public function testFollow(): void {

		$this->assertPlay(['sent' => ['1-8,26-30', '1-8,26-30,36-40'], 'most' => 1, 'season' => '1-8,26-30,36-40'], 'drop("26-30"); drop("36-40");', 'deux tracés coup sur coup');
		$this->assertPlay(['sent' => ['1-8,26-30', '1-8,26-30,36-40,44-48'], 'most' => 1, 'season' => '1-8,26-30,36-40,44-48'], 'drop("26-30"); drop("36-40"); drop("44-48");', 'trois tracés, le dernier attend seul et porte les deux');
		$this->assertPlay(['sent' => ['1-8,26-30', '1-8,26-30,36-40'], 'season' => '1-8,26-30,36-40'], 'drop("26-30"); await answered(); drop("36-40");', 'un tracé après la réponse part seul');

	}

	/** Un refus rend la dernière saison enregistrée et abandonne ce qui attendait. */
	public function testRefusal(): void {

		$this->assertPlay(['sent' => ['1-8,26-27'], 'season' => '1-8'], 'answers.push("refused"); drop("26-27"); drop("36-40");', 'le premier refusé, le second ne part pas');
		$this->assertPlay(['sent' => ['1-8,26-30', '1-8,26-30,36-37'], 'season' => '1-8,26-30'], 'answers.push("done", "refused"); drop("26-30"); drop("36-37");', 'le second refusé rend le premier');
		$this->assertPlay(['sent' => ['1-8,26-30'], 'season' => '1-8'], 'answers.push("cut"); drop("26-30"); drop("36-40");', 'une coupure rend la saison d\'avant');

	}

	/** Une réponse dont le rendu lève ne fige pas le rang, et la fin d'une autre requête sur le rang ne compte pas. */
	public function testEnd(): void {

		$this->assertPlay(['sent' => ['1-8,26-30', '1-8,36-40'], 'season' => '1-8,36-40'], 'answers.push("broken"); drop("26-30"); await answered(); await wait(20); drop("36-40");', 'rendu cassé, compté comme un refus, le tracé suivant part encore');
		$this->assertPlay(['sent' => ['1-8,26-30', '1-8,26-30,36-40'], 'most' => 1], 'drop("26-30"); drop("36-40"); row.dispatchEvent({type: "ajaxAfterFetch", detail: {failed: false, trigger: {}}});', 'fin d\'une requête d\'une case du rang');

	}

	/** Un rang que la réponse a retiré de la page n'envoie plus ce qui l'attendait. */
	public function testDetached(): void {

		$this->assertPlay(['sent' => ['1-8,26-30']], 'drop("26-30"); drop("36-40"); row.isConnected = false;', 'grille rendue entière');

	}

	private function assertPlay(array $expected, string $gestures, string $message): void {
		$this->assertEquals($expected, array_intersect_key($this->play($gestures), $expected), $message);
	}

	/**
	 * Joue des tracés et rend `sent`, la saison postée par envoi, `most`, le plus grand nombre d'envois à la fois, et
	 * `season`, la saison du rang à la fin. Le serveur simulé répond en 20 ms, dans l'ordre, ce que dit `answers`, et
	 * accepte au-delà.
	 */
	private function play(string $gestures): array {

		return \scene\NodeTest::run($this, '
			const vm = require("vm");
			const fs = require("fs");

			const sent = [], answers = [];
			let flying = 0, most = 0, replies = 0;

			const wait = delay => new Promise(resolve => setTimeout(resolve, delay));

			const getSeason = body => {
				const weeks = [];
				for(let position = 0; body.has("windowWeeks["+ position +"][0]"); position++) {
					weeks.push(body.get("windowWeeks["+ position +"][0]") +"-"+ body.get("windowWeeks["+ position +"][1]"));
				}
				return weeks.join(",");
			};

			const fakeFetch = (url, settings) => new Promise((resolve, reject) => {

				const season = getSeason(new URLSearchParams(settings.body));

				sent.push(season);
				most = Math.max(most, ++flying);

				const answer = answers.shift() ?? "done";

				setTimeout(() => {
					flying--;
					replies++;
					if(answer === "cut") {
						reject(new TypeError("Failed to fetch"));
					} else {
						resolve({ok: true, status: 200, headers: {get: () => null}, text: () => Promise.resolve(JSON.stringify({season: (answer === "done") ? season : null, broken: answer === "broken"}))});
					}
				}, 20);

			});

			const listeners = {};

			const row = {
				dataset: {season: "1-8", species: "54"},
				attributes: {},
				isConnected: true,
				getAttribute(name) { return this.attributes[name] ?? null; },
				hasAttribute(name) { return name in this.attributes; },
				setAttribute(name, value) { this.attributes[name] = value; },
				qsa() {},
				addEventListener(name, listener) { (listeners[name] ??= []).push(listener); },
				removeEventListener(name, listener) { listeners[name] = (listeners[name] ?? []).filter(other => other !== listener); },
				dispatchEvent(event) { [...(listeners[event.type] ?? [])].forEach(listener => listener(event)); }
			};

			const grid = {dataset: {structure: "77", formula: "1", urlSeason: "/toolbox/compositionSpecies:doUpdateSeason"}};

			const ignore = () => {};

			const document = {
				documentElement: {lang: "fr"},
				delegateEventListener: ignore,
				addEventListener: ignore,
				dispatchEvent: ignore,
				querySelector: () => null,
				querySelectorAll: () => []
			};

			const window = {addEventListener: ignore, matchMedia: () => ({matches: true, addEventListener: ignore})};

			const context = vm.createContext({
				window, document, Headers, AbortSignal, AbortController, DOMException, URLSearchParams, FormData, clearTimeout, setTimeout,
				Element: class {},
				matchMedia: window.matchMedia,
				CustomEvent: class { constructor(type, options) { this.type = type; this.detail = options.detail; } },
				HTMLFormElement: class {},
				fetch: fakeFetch,
				Lime: {
					Alert: {hideErrors: ignore, showStaticError: ignore},
					Escape: {register: ignore},
					Dropdown: {purge: ignore, close: ignore},
					History: {currentTimestamp: 1}
				}
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/ajax.js').', "utf8") +";globalThis.Ajax = Ajax;", context);

			// La réponse réussie réécrit la saison du rang, comme `getSeasoned()` ; un refus rend ses erreurs.
			context.Ajax.Query.prototype.renderOk = json => {
				if(json.broken) {
					return Promise.reject(new Error("rendu cassé"));
				}
				if(json.season !== null) {
					row.dataset.season = json.season;
				}
				return Promise.resolve(json.season === null);
			};
			context.Ajax.Query.prototype.renderKo = () => Promise.resolve();

			vm.runInContext(fs.readFileSync('.json_encode(__DIR__.'/../static/js/composition.js').', "utf8") +";globalThis.Season = ToolboxCompositionSeason;", context);

			const Season = context.Season;
			Season.draw = ignore;
			Season.cancel = ignore;
			Season.preview = ignore;

			// Le rendu qui lève relance son erreur hors de toute promesse tenue, que la page tait par `window.onerror`.
			process.on("unhandledRejection", ignore);

			// Un tracé lâché part de la saison du rang, comme `start()` la lit.
			const drop = interval => Season.save(grid, row, Season.merge([...Season.read(row), interval.split("-").map(week => parseInt(week))]));

			const answered = async () => {
				const before = replies;
				while(replies === before) {
					await wait(1);
				}
			};

			(async () => {
				'.$gestures.'
				const start = Date.now();
				do {
					await wait(10);
				} while((flying > 0 || row.seasonSending) && Date.now() - start < 2000);
				await wait(30);
				process.stdout.write(JSON.stringify({sent, most, season: row.dataset.season}));
				process.exit(0);
			})();
		', 'ce test éprouve les tracés de saison des paniers');

	}

}
?>
