<?php
namespace town;

/**
 * La valeur d'une pièce du bourg (`static/js/town.js`, `TownTreasury`), éprouvée sous node sur les fichiers servis, par
 * `new TownScene()` comme la page la monte, sur des charges écrites ici : elle vient de la trésorerie, jusqu'à ce que les
 * flux des lieux dépassent `TownTreasury.FLOWS_BEYOND` fois la trésorerie, où elle vient d'eux. Seule la valeur d'une pièce
 * change alors : les montants restent ceux de la charge.
 *
 * Toute la charge tient en décembre, sur une seule écriture, comme l'exercice qui a fait poser la règle.
 *
 * Lancement : dev/test package=town file=Coin
 */
class CoinTest extends \Test {

	/**
	 * Une écriture de décembre porte 61 fois la trésorerie : sans la règle, une pièce de 5 € et 29 277 trajets.
	 */
	public function testFlowsFarBeyondTheTreasuryMakeTheCoin(): void {

		$scene = $this->scene(2402.66, 146386);

		$this->assertEquals(500, $scene['coin'], 'la pièce suit les flux');
		$this->assertEquals(292, $scene['trips'], 'autour de 300 trajets, et non 29 277');

	}

	/**
	 * Juste sous le seuil, le pire cas laissé en l'état, puis sur le seuil et juste au-delà : chacun des trois donne une pièce
	 * à sa propre lecture, une règle à 2, à 3 inclus ou à 4 les confondant.
	 */
	public function testThresholdIsThreeTimesTheTreasury(): void {

		$this->assertEquals(100, $this->scene(50000, 149500)['coin'], 'à 2,99 fois, la pièce reste celle de la trésorerie');
		$this->assertEquals(100, $this->scene(50000, 150000)['coin'], 'à 3 fois tout juste aussi');
		$this->assertEquals(500, $this->scene(50000, 150500)['coin'], 'à 3,01 fois, elle suit les flux');

	}

	/**
	 * Un exercice sans mouvement reste comme il était : sa pièce vaut 1 et rien ne part.
	 */
	public function testNoTreasuryAndNoFlowsChangeNothing(): void {

		$scene = $this->scene(0, 0);

		$this->assertEquals(1, $scene['coin'], 'la pièce de l\'exercice sans mouvement');
		$this->assertEquals(0, $scene['trips'], 'aucun trajet');

	}

	/**
	 * Des flux sans aucune trésorerie : la pièce suit les flux, sans division par zéro ni trajet par euro.
	 */
	public function testFlowsWithoutTreasuryMakeTheCoin(): void {

		$scene = $this->scene(0, 200000);

		$this->assertEquals(500, $scene['coin'], 'la pièce suit les flux');
		$this->assertEquals(400, $scene['trips'], 'autour de 400 trajets');

	}

	/**
	 * Le changement de pièce ne touche aucun montant : ce qui est entré et sorti de la trésorerie, le solde, le net d'un lieu
	 * et le détail de sa fiche, ni la part d'un lieu qui se tait, rapportée à la trésorerie et non aux flux.
	 */
	public function testAmountsStayThoseOfThePayload(): void {

		$scene = $this->scene(2402.66, 146386);

		$this->assertEquals(2402.66, $scene['moved'], 'la trésorerie entrée et sortie est celle de la charge');
		$this->assertEquals(1201.33, $scene['balance'], 'le solde de la fin de l\'exercice aussi');
		$this->assertEquals(146386, $scene['flowsIn'] + $scene['flowsOut'], 'les flux des lieux aussi');
		$this->assertEquals($scene['flowsIn'], $scene['customersNet'], 'le net du lieu qui encaisse aussi');
		$this->assertEquals($scene['flowsIn'], $scene['customersSheet'], 'et sa fiche');
		$this->assertEquals(FALSE, $scene['smallQuiet'], 'un lieu qui pèse 5 % de la trésorerie garde son étiquette, si petit soit-il devant les flux');

	}

	/**
	 * `$treasury` entre et sort à parts égales et `$flows` se partage entre un lieu qui encaisse et un qui paie, tout en
	 * décembre, hors les 120 € du lieu qui reste petit devant les flux.
	 */
	private function scene(float $treasury, float $flows): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const any = () => new Proxy(function() {}, {
				get: (target, key) => (key === Symbol.toPrimitive) ? () => 0 : (key in target) ? target[key] : (target[key] = any()),
				set: (target, key, value) => { target[key] = value; return true; },
				apply: () => any(),
				construct: () => any()
			});

			const source = ["town", "townVehicles", "townCurves", "townLedger", "townBubbles", "townSheet", "townConvoys"].map(file => readFileSync(directory + "/accounting/town/static/js/" + file + ".js", "utf8")).join("\n");
			const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, documentElement: { lang: "fr" }, createElement: () => any() }, console, matchMedia: () => ({ matches: false }), ResizeObserver: any(), AbortController, Intl, location: { search: "" }, URLSearchParams, SceneScroll: any(), SceneSwap: any(), SceneSpeed: class { factor = 1; } });
			const { TownScene, TownFlows } = vm.runInContext(source + "\n;({ TownScene, TownFlows })", context);

			const treasury = '.json_encode($treasury).';
			const flows = '.json_encode($flows).';
			const small = (flows > 0) ? 120 : 0;

			const months = Array.from({ length: 12 }, (_, month) => "2023-" + String(month + 1).padStart(2, "0"));
			const december = amount => months.map((_, month) => (month === 11) ? amount : 0);
			const account = (code, entries, exits) => ({ account: code, label: "", in: december(entries), out: december(exits) });

			const payload = {
				structure: 1,
				financialYear: { id: 1, start: "2023-01-01", end: "2023-12-31", months },
				treasury: { opening: 0, in: december(treasury * 3 / 4), out: december(treasury / 4), balance: december(treasury / 2), weeks: [], lowest: { date: "2023-01-01", balance: 0 } },
				places: {
					customers: [account("70100000", flows / 2, 0)],
					staff: [account("64100000", 0, flows / 2 - small)],
					other: [account("75800000", 0, small)]
				},
				result: { income: months.map(() => 0), expense: months.map(() => 0) },
				balances: {}
			};

			const scene = new TownScene(Object.assign(any(), { dataset: { town: JSON.stringify(payload), texts: JSON.stringify({ months, monthsShort: months, head: { year: "", months, season: "" } }) } }));

			const places = Object.keys(payload.places);
			const end = 12 * TownScene.MONTH - TownFlows.STOP;
			const sum = series => series.reduce((total, value) => total + value, 0);

			process.stdout.write(JSON.stringify({
				coin: scene.treasury.coin,
				moved: scene.treasury.moved,
				balance: scene.treasury.balanceAt(end),
				trips: sum(places.flatMap(place => scene.flows.coins(place).flat())),
				flowsIn: sum(places.map(place => sum(scene.flows.places[place].entries))),
				flowsOut: sum(places.map(place => sum(scene.flows.places[place].exits))),
				customersNet: scene.flows.netAt("customers", end),
				customersSheet: scene.flows.month("customers", 11).net.after,
				smallQuiet: scene.flows.isQuiet("other")
			}));
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la valeur d\'une pièce du bourg');

	}

}
?>
