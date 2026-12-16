<?php
namespace town;

/**
 * Les fiches du bourg (`static/js/townSheet.js`, `TownSheet`), éprouvées sous node sur une charge écrite ici et sur les
 * mots que la page lui donne (`TownUi::getTexts()`), dont chacun a ainsi sa clé : quelle clé a une fiche, ce que chacune
 * additionne, au centime et à l'euro, et le sens de la dette des associés, qui suit leur étiquette. La carte que
 * `render()` écrit se juge dans Chrome.
 *
 * Lancement : dev/test package=town file=Sheet
 */
class SheetTest extends \Test {

	/**
	 * Une clé a une fiche quand ce qu'elle nomme existe : un mois de l'exercice, un lieu bâti, même sans flux, une famille du
	 * quai, une pile de l'étalage. Les écritures du dernier jour, la remorque, l'étalage, la banque, la malle et le stock
	 * n'en ont que si la charge les porte.
	 */
	public function testEveryKeyHasItsSheetOrNone(): void {

		$keys = $this->run('
			const valid = ["pig", "year", "lowest", "president", "trailer", "quay", "stall:plants", "stall:products", "result:0", "result:2", "income:1", "expense:2", "treasury:0", "month:associates:2", "month:customers:0", "associates", "investments", "state", "staff", "closing:68", TownQuay.getKey("plants"), TownStall.getKey("plants", 0), TownStall.getKey("plants", TownSales.OTHERS)];
			const invalid = [null, undefined, "", "result", "result:3", "result:-1", "result:1.5", "result:x", "treasury:", "month:customers", "month:unknown:0", "month:customers:0:1", "stall:unknown", "closing:60", "unknown", "bank", "other", "stock", TownQuay.getKey("livestock"), TownStall.getKey("plants", 3), TownStall.getKey("products", TownSales.OTHERS)];

			const closed = sheets(true);
			const open = sheets(false, { assets: false, sales: false });

			emit({
				valid: valid.filter(key => closed.has(key) === false),
				invalid: invalid.filter(key => closed.has(key)),
				open: ["closing:68", "trailer", "stall:plants", TownStall.getKey("plants", 0), "pig", "investments"].map(key => [key, open.has(key)]),
				gapped: ["bank", "stock"].map(key => [key, sheets(true, { gapped: true }).has(key)])
			});
		');

		$this->assertEquals([], $keys['valid'], 'chaque clé que la scène pose a sa fiche, l\'État et les salaires sans flux compris');
		$this->assertEquals([], $keys['invalid'], 'une clé qui ne nomme rien n\'en a pas, ni un mois hors de l\'exercice, ni une famille ou une pile absente, ni la banque, la malle ou le stock que la charge ne porte pas');
		$this->assertEquals([['bank', TRUE], ['stock', TRUE]], $keys['gapped'], 'la banque et le stock ont la leur quand la charge les porte');
		$this->assertEquals([['closing:68', FALSE], ['trailer', FALSE], ['stall:plants', FALSE], ['sale:plants:0', FALSE], ['pig', TRUE], ['investments', TRUE]], $keys['open'], 'sans clôture, sans fiches d\'immobilisation ni ventes dans la charge, ni écriture du dernier jour, ni remorque, ni étalage');

	}

	/**
	 * La fiche du résultat d'un mois : le mois puis le cumul, signés. Au dernier mois d'un exercice clos, une note dit le
	 * résultat d'avant les écritures du dernier jour. Les produits et les charges d'un mois se lisent poste par poste, à deux
	 * chiffres, puis compte par compte, sans rien des ventes : la fiche s'en tient à la comptabilité.
	 */
	public function testResultAndPostsOfAMonth(): void {

		$sheets = $this->run('
			const closed = sheets(true);
			const open = sheets(false);

			emit({
				first: read(closed.get("result:0")),
				last: read(closed.get("result:2")),
				open: read(open.get("result:2")),
				income: read(closed.get("income:0")),
				expense: read(closed.get("expense:1")),
				lastDay: read(closed.get("expense:2")),
				openLastDay: read(open.get("expense:2")),
				grouped: [sheets(true, { grouped: true })].map(sheet => {
					const others = TownClosingCard.getLines(sheet.result.getLastDay()).find(({ class: number }) => number === TownClosingCard.OTHERS);
					const { title, items } = sheet.get("result:2").sections[0];
					return [title, items.map(({ account, amount }) => [account, amount]), items.reduce((total, { amount }) => total + amount, 0) === others.shown, others.shown];
				})[0],
				spread: [sheets(true, { spread: true })].map(sheet => {
					const others = TownClosingCard.getLines(sheet.result.getLastDay()).find(({ class: number }) => number === TownClosingCard.OTHERS);
					return [sheet.get("result:2").sections[0].items.map(({ account, amount }) => [account, amount]), others.shown];
				})[0],
				half: plain(sheets(true, { half: true }).get("closing:70").note),
				counts: [sheets(true, { grouped: true }).get("result:2").sections[0], closed.get("income:0").sections[0]].map(({ counts }) => [counts.count, counts.more[1]]),
				lone: closed.get("result:2").sections,
				leaked: [read(sheets(false, { leaked: true }).get("expense:2")).note, read(sheets(false, { leaked: true }).get("result:2")).note, sheets(false, { leaked: true }).has("closing:68")]
			});
		');

		$this->assertEquals('Le résultat à la fin de janvier', $sheets['first']['title'], 'le titre nomme le mois');
		$this->assertEquals([
			['Le mois', ['Produits', '+1 000 €', FALSE], ['Charges', '-250 €', TRUE], ['Résultat du mois', '+750 €', FALSE]],
			['Depuis le début de l\'exercice', ['À la fin du mois précédent', '0 €', FALSE], ['À la fin du mois', '+750 €', FALSE]],
		], $sheets['first']['blocks'], 'le mois, puis le cumul avant et après lui');
		$this->assertEquals(NULL, $sheets['first']['note'], 'aucune note avant le dernier mois');

		$this->assertEquals([
			['Le mois', ['Produits', '0 €', FALSE], ['Charges', '-400 €', TRUE], ['Résultat du mois', '-400 €', TRUE]],
			['Depuis le début de l\'exercice', ['À la fin du mois précédent', '+1 220 €', FALSE], ['À la fin du mois', '+820 €', FALSE]],
		], $sheets['last']['blocks'], 'le dernier mois compte les écritures du dernier jour');
		$this->assertEquals('Avant les écritures du 31 mars, le résultat était de +1 220 €.', $sheets['last']['note'], 'et une note dit le résultat d\'avant elles');
		$this->assertEquals(NULL, $sheets['open']['note'], 'un exercice ouvert n\'a pas cette note');
		$this->assertEquals(['Autres écritures du 31 mars', [['65', -300], ['62', -1]], TRUE, -301], $sheets['grouped'], 'la ligne « Autres écritures » de la carte ouvre le dernier mois, qui nomme ses classes au montant que la carte leur donne, au plus fort reste, et qui refont la ligne');
		$this->assertEquals([['{value} classes', '{value} autres classes, {amount}'], ['{value} comptes', '{value} autres comptes, {amount}']], $sheets['counts'], 'la section des autres écritures compte des classes, dans son pied et dans son repli, et une section de comptes garde les siens');
		$this->assertEquals([[['65', -200], ['62', -100]], -300], $sheets['spread'], 'des autres écritures de −300,55 €, que la carte écrit −300, se répartissent ces −300 € entre leurs classes, et non les −301 € de leur arrondi seul');
		$this->assertTrue(str_contains($sheets['half'], 'changent le résultat de +480 €'), 'des écritures qui font 479,50 € tout juste, que la somme des flottants rend 479,4999…, changent le résultat de +480 €, comme la carte et son panneau : '.$sheets['half']);
		$this->assertEquals([], $sheets['lone'], 'sans ligne « Autres écritures », le dernier mois n\'a pas de section');

		$this->assertEquals('Les produits de janvier', $sheets['income']['title']);
		$this->assertEquals('1 000 € hors taxes inscrits dans le mois.', $sheets['income']['subtitle'], 'le sous-titre dit le total du mois');
		$this->assertEquals([
			['Par poste', ['Ventes (70)', '1 000 €', FALSE]],
		], $sheets['income']['blocks'], 'les postes refont le total, et rien ne vient des ventes, même quand la charge les porte');
		$this->assertEquals([['Produits du mois, par compte', FALSE, ['70100000', 'Ventes de légumes', 900], ['70600000', 'Prestations', 100]]], $sheets['income']['sections'], 'puis les comptes, les plus gros d\'abord');

		$this->assertEquals([
			['Par poste', ['Autres charges (65)', '50 €', FALSE], ['Achats (60)', '-20 €', TRUE]],
		], $sheets['expense']['blocks'], 'un poste remboursé plus qu\'acheté passe en rouge, sous les autres');
		$this->assertEquals([['Charges du mois, par compte', FALSE, ['60112000', 'Plants', -50], ['65100000', 'Redevances', 50], ['60610000', 'Eau', 30]]], $sheets['expense']['sections'], 'les comptes rangés par montant absolu');
		$this->assertEquals(NULL, $sheets['expense']['note'], 'un mois avant le dernier n\'a pas de part du dernier jour, même dans un exercice clos');

		$this->assertEquals('Dont 400 € passés le 31 mars sans mouvement d\'argent.', $sheets['lastDay']['note'], 'au dernier mois d\'un exercice clos, la part du dernier jour');
		$this->assertEquals(NULL, $sheets['openLastDay']['note'], 'aucune dans un exercice ouvert');
		$this->assertEquals([NULL, NULL, FALSE], $sheets['leaked'], 'ni note ni fiche d\'écriture quand le dernier jour seul est dans la charge : la clôture ne se lit qu\'à sa clé');

	}

	/**
	 * La fiche d'un lieu sur l'exercice : ce qui en est venu et ce qui y est parti, le solde de ses racines au premier et
	 * au dernier jour, dans le sens de son étiquette pour une dette, puis ses comptes. Les investissements listent leurs
	 * immobilisations quand la charge les porte.
	 */
	public function testPlaceOverTheYear(): void {

		$sheets = $this->run('
			const closed = sheets(true);

			emit({
				associates: read(closed.get("associates")),
				customers: read(closed.get("customers")),
				investments: read(closed.get("investments")),
				open: read(sheets(false).get("associates")).blocks[2],
				unread: read(sheets(true, { assets: false }).get("investments"))
			});
		');

		$this->assertEquals('Les associés', $sheets['associates']['title']);
		$this->assertEquals([
			['Ce qui en vient', ['Apports, en janvier', '5 000 €', FALSE]],
			['Ce qui y part', ['Remboursements, en mars', '6 200 €', FALSE]],
			['Ce qui leur est dû, au compte 455', ['Au 1er janvier', 'dû 800 €', FALSE], ['Apporté moins rendu dans l\'exercice', '-1 200 €', TRUE], ['Sans mouvement d\'argent, le 31 mars', '+150 €', FALSE], ['Au 31 mars', 'doivent 250 €', FALSE]],
			['Le capital, au compte 101', ['Au 1er janvier', '1 000 €', FALSE], ['Au 31 mars', '1 000 €', FALSE]],
		], $sheets['associates']['blocks'], 'le compte courant se dit en dette, comme l\'étiquette, avec ce qui l\'a fait bouger, frais du dernier jour à part ; le capital en solde, et la subvention, nulle, n\'a pas de bloc');
		$this->assertEquals(['Ce qui leur est dû, au compte 455', ['Au 1er janvier', 'dû 800 €', FALSE], ['Apporté moins rendu dans l\'exercice', '-1 200 €', TRUE], ['Au 31 mars', 'doivent 400 €', FALSE]], $sheets['open'], 'un exercice ouvert n\'a pas de dernier jour');
		$this->assertEquals([['Par compte de contrepartie', TRUE, ['45500000', 'Compte courant', -1200.4]]], $sheets['associates']['sections'], 'le compte, signé vu de la trésorerie');
		$this->assertEquals(NULL, $sheets['associates']['note'], 'sans rémunération du dernier jour, ni note ni section des rémunérations');

		$this->assertEquals([['Ventes de l\'exercice, hors taxes', FALSE, ['70100000', 'Ventes de légumes', 1400], ['70600000', 'Prestations', 100]]], array_slice($sheets['customers']['sections'], 1), 'les ventes listent leurs comptes de produits');

		$this->assertEquals('900 € sortis de la trésorerie pour s\'équiper, TVA comprise.', $sheets['investments']['subtitle'], 'le sous-titre dit ce qui est sorti');
		$this->assertEquals([
			['Par compte de contrepartie', TRUE, ['21540000', 'Matériel', -900]],
			['Immobilisations inscrites, hors taxes', FALSE, [NULL, 'Matériel', 1000.3], [NULL, 'Logiciels', 450.4]],
		], $sheets['investments']['sections'], 'puis les immobilisations, une ligne par compte du plan, sans numéro, deux fiches du même compte additionnées');
		$this->assertEquals('Les investissements nommés le sont au mois de leur inscription en comptabilité, pas de leur règlement.', $sheets['investments']['note']);
		$this->assertEquals([['Par compte de contrepartie', TRUE, ['21540000', 'Matériel', -900]]], $sheets['unread']['sections'], 'sans les fiches dans la charge, ni leur section');
		$this->assertEquals(NULL, $sheets['unread']['note'], 'ni leur note');

	}

	/**
	 * La fiche d'un lieu dans un mois, celle d'un mois du sud quand le ruban le suit. Celle des associés dit leur compte
	 * courant comme leur étiquette, « dû » ou « doivent », et jamais un montant signé que l'étiquette contredit. Un mois
	 * sans mouvement le dit.
	 */
	public function testPlaceInAMonth(): void {

		$sheets = $this->run('
			const closed = sheets(true);

			emit({
				contribution: read(closed.get("month:associates:0")),
				quiet: read(closed.get("month:associates:1")),
				refund: read(closed.get("month:associates:2")),
				customers: read(closed.get("month:customers:2"))
			});
		');

		$this->assertEquals('Les associés en janvier', $sheets['contribution']['title']);
		$this->assertEquals([
			['Le mois', ['Entrées', '+5 000 €', FALSE], ['Sorties', '0 €', FALSE]],
			['Ce qui leur est dû, au compte 455', ['À la fin du mois précédent', 'dû 800 €', FALSE], ['À la fin du mois', 'dû 5 800 €', FALSE]],
		], $sheets['contribution']['blocks'], 'un apport fait monter ce qui leur est dû, que la fiche dit comme l\'étiquette');
		$this->assertEquals([['Dans le mois, par compte de contrepartie', TRUE, ['45500000', 'Compte courant', 5000]]], $sheets['contribution']['sections']);

		$this->assertEquals([
			['Le mois', ['Aucun mouvement', '0 €', FALSE]],
			['Ce qui leur est dû, au compte 455', ['À la fin du mois précédent', 'dû 5 800 €', FALSE], ['À la fin du mois', 'dû 5 800 €', FALSE]],
		], $sheets['quiet']['blocks'], 'un mois sans mouvement le dit, et la dette reste');
		$this->assertEquals([], $sheets['quiet']['sections'][0][2] ?? [], 'sans aucun compte');

		$this->assertEquals(['À la fin du mois', 'doivent 250 €', FALSE], $sheets['refund']['blocks'][1][2], 'rendus plus qu\'ils n\'ont apporté, ce sont eux qui doivent, frais du dernier jour déduits');

		$this->assertEquals([
			['Le mois', ['Entrées', '0 €', FALSE], ['Sorties', '-20 €', TRUE]],
			['Depuis le début de l\'exercice', ['À la fin du mois précédent', '+1 500 €', FALSE], ['À la fin du mois', '+1 480 €', FALSE]],
		], $sheets['customers']['blocks'], 'un autre lieu dit son net cumulé, signé vu de la trésorerie');

	}

	/**
	 * Le solde d'une racine au dernier jour se refait au centime en additionnant les rangs de son bloc, comme à la maquette
	 * (`FICHES`, `donnees.js`) : le premier jour, ce que la trésorerie y a apporté ou en a reçu, puis ce qui s'y est écrit
	 * sans argent, mois par mois, le dernier jour d'un exercice clos à part. La banque dit son emprunt et ce qui a baissé sa
	 * dette sans la trésorerie, puis ses intérêts restés à régler ; les charges, ce que leur montant compte et ce qu'il ne
	 * compte pas ; les salaires, ce que l'exercice en compte ; l'usure et la quote-part ont leur fiche, que leur convoi ouvre.
	 */
	public function testBalancesAddUp(): void {

		$sheets = $this->run('
			const closed = sheets(true, { gapped: true });
			const open = sheets(false, { gapped: true });

			emit({
				associates: read(closed.get("associates")),
				associatesAmounts: amounts(closed.get("associates")),
				openAmounts: amounts(open.get("associates")),
				bank: read(closed.get("bank")),
				bankAmounts: amounts(closed.get("bank")),
				staff: read(closed.get("staff")),
				suppliers: read(closed.get("suppliers")),
				investments: read(closed.get("investments")),
				wear: read(closed.get("convoy:68")),
				openWear: read(open.get("convoy:68")),
				share: read(closed.get("convoy:747")),
				absent: [sheets(true).has("convoy:68"), closed.has("convoy:60"), closed.has("convoy:")],
				stock: read(closed.get("stock")),
				stockAmounts: amounts(closed.get("stock")),
				openStock: read(open.get("stock")),
				closing: read(closed.get("closing:64")),
				closingAmounts: amounts(closed.get("closing:64")),
				branches: [closed, ...[1000, 1000.01, 900].map(alone => sheets(true, { gapped: true, alone }))].map(branch),
				whole: read(sheets(true, { gapped: true, alone: 1000 }).get("closing:64")),
				cent: read(sheets(true, { gapped: true, alone: 1000.01 }).get("closing:64")),
				digits: [0.01, -0.5, 0.99, 1, -1, 12, 1024.07 - 1023.07].map(TownSheet.getDigits),
				written: [1000.01, 999.5].map(alone => sheets(true, { gapped: true, alone }).get("closing:64").blocks[0].rows[2] ?? { value: null, negative: null }).map(({ value, negative }) => [value, negative]),
				sixty: [sheets(true, { gapped: true, alone: 1000.6 })].map(sheet => {
					const { amount, digits } = sheet.get("closing:64").blocks[0].rows[2] ?? { amount: null, digits: null };
					return [(amount === null) ? null : cents(amount), digits, (amount === null) ? null : sheet.get("staff").note.includes(sheet.write(-amount, false, digits))];
				})[0],
				mixedClosing: read(sheets(true, { gapped: true, mixed: true }).get("closing:64")),
				penny: [0.4, 0.6].map(penny => plain(sheets(true, { penny }).get("staff").note)),
				fourty: plain(sheets(true, { gapped: true, alone: 1000.4 }).get("staff").note),
				state: read(closed.get("state")),
				paid: read(sheets(true, { gapped: true, paid: true }).get("state")),
				refunded: read(sheets(true, { gapped: true, refunded: true }).get("associates")),
				mixed: read(sheets(true, { gapped: true, mixed: true }).get("associates")),
				mixedAmounts: amounts(sheets(true, { gapped: true, mixed: true }).get("associates")),
				empty: read(sheets(true).get("state"))
			});
		');

		$addsUp = function(array $block, string $label): void {
			$this->assertEquals(round(end($block), 2), round(array_sum(array_slice($block, 1, -1)), 2), $label.' : les rangs refont le solde du dernier jour, au centime');
		};

		$addsUp($sheets['associatesAmounts'][2], 'compte courant, exercice clos');
		$addsUp($sheets['associatesAmounts'][3], 'capital, exercice clos');
		$addsUp($sheets['openAmounts'][2], 'compte courant, exercice ouvert');
		$this->assertEquals(['Ce qui leur est dû, au compte 455', 800, -1200.4, 950, 549.6], $sheets['associatesAmounts'][2], 'le compte courant au centime, le dernier jour à part, frais avancés et rémunérations');
		$this->assertEquals([
			'Le capital, au compte 101', ['Au 1er janvier', '1 000 €', FALSE], ['Apporté par la trésorerie dans l\'exercice', '+500 €', FALSE], ['Sans mouvement d\'argent, février', '+200 €', FALSE], ['Au 31 mars', '1 700 €', FALSE]
		], $sheets['associates']['blocks'][3], 'le capital apporté par la trésorerie, puis passé sans argent, au mois où il s\'écrit');
		$this->assertEquals([
			['Ce qui en vient', ['Apports, en janvier', '5 000 €', FALSE]],
			['Ce qui y part', ['Remboursements, en mars', '6 200 €', FALSE]],
		], array_slice($sheets['associates']['blocks'], 0, 2), 'les apports et les remboursements nommés par leur période, sans le capital, qui a son bloc');
		$this->assertEquals(['Capital apporté par la trésorerie', ['Apports, en février', '500 €', FALSE]], $sheets['associates']['blocks'][4], 'le capital apporté par la trésorerie, par sa période');
		$this->assertEquals(['Ce qui y part', ['Remboursements, de janvier à mars', '6 500 €', FALSE]], $sheets['refunded']['blocks'][1], 'le capital que la trésorerie rend compte avec les remboursements, à son mois');
		$this->assertEquals('Le 31 mars, 800 € de rémunérations s\'ajoutent à ce qui leur est dû, sans mouvement d\'argent.', $sheets['associates']['note'], 'les rémunérations du dernier jour ont leur note');
		$this->assertEquals(['Rémunérations inscrites le 31 mars', FALSE, ['45500000', 'Compte courant', 800]], end($sheets['associates']['sections']), 'et leur section, le seul compte courant crédité, qui refait la note ; les cotisations ne sont pas aux associés');

		$addsUp($sheets['mixedAmounts'][2], 'compte courant, pièce qui crédite et débite le 455');
		$this->assertEquals(150 + 500, $sheets['mixedAmounts'][2][3], 'le dernier jour ajoute au dû les frais avancés et le net de la pièce au 455');
		$this->assertEquals('Le 31 mars, 500 € de rémunérations s\'ajoutent à ce qui leur est dû, sans mouvement d\'argent.', $sheets['mixed']['note'], 'la note dit ce net');
		$this->assertEquals(['Rémunérations inscrites le 31 mars', FALSE, ['45500000', 'Compte courant', 500]], end($sheets['mixed']['sections']), 'et la section le refait, 800 crédités moins 300 débités au même compte : sa somme tombe sur ce que le dernier jour ajoute au dû');

		// La branche de la clôture des salaires, lue sur la donnée : la part et le reste (`getStaffShare()`), le nom de la classe
		// sur la carte, la note qui nomme les rémunérations quand elles ne sont qu'une part, et les décimales de chaque rang
		[$gapped, $whole, $cent, $negative] = $sheets['branches'];

		$this->assertEquals([['remunerated' => 800, 'rest' => 300, 'whole' => FALSE], 'Salaires et cotisations', TRUE, [0, 0, 0], TRUE], $gapped, 'les cotisations de la pièce et une paie de 100 € le même jour laissent un reste au 64, mesuré sur le net au 455 comme la note des salaires');
		$this->assertEquals([['remunerated' => 1000, 'rest' => 0, 'whole' => TRUE], 'Rémunérations des associés', FALSE, [0], TRUE], $whole, 'une pièce seule au 64 et au 455 fait tout le 64 : la classe prend le nom des rémunérations, sans part ni reste');
		$this->assertEquals([['remunerated' => 1000, 'rest' => 0.01, 'whole' => FALSE], 'Salaires et cotisations', TRUE, [0, 0, 2], TRUE], $cent, 'un centime de reste suffit à garder le nom de la classe, et ce reste s\'écrit avec ses centimes');
		$this->assertEquals([['remunerated' => 1000, 'rest' => -100, 'whole' => FALSE], 'Salaires et cotisations', TRUE, [0, 0, 0], TRUE], $negative, 'un 64 crédité le même jour laisse un reste négatif, qui garde aussi le nom de la classe');

		$this->assertEquals('Salaires et cotisations', $sheets['closing']['title'], 'avec un reste, la clôture des salaires garde le titre de sa classe');
		$this->assertEquals([
			'Son effet sur le résultat', ['Charge, aux comptes 64', '-1 100 €', TRUE], ['Dont rémunérations inscrites aux comptes des associés', '-800 €', TRUE], ['Dont autres salaires et cotisations', '-300 €', TRUE]
		], $sheets['closing']['blocks'][0], 'et dit la part des rémunérations, la mesure de la note des salaires, puis le reste');
		$this->assertEquals(round($sheets['closingAmounts'][0][1], 2), round($sheets['closingAmounts'][0][2] + $sheets['closingAmounts'][0][3], 2), 'la part des rémunérations et le reste refont la charge du 64, au centime');
		$this->assertEquals(['Dont autres salaires et cotisations', '-0,01 €', TRUE], $sheets['cent']['blocks'][0][3], 'un reste d\'un centime ne s\'écrit pas 0 €');
		$this->assertEquals([2, 2, 2, 0, 0, 0, 0], $sheets['digits'], 'un montant s\'écrit avec ses centimes sous un euro, dans un sens comme dans l\'autre, et à l\'euro au-delà, un euro exact compris quand la soustraction de deux montants au centime le rend en 0,99999…');
		$this->assertEquals([["\u{2212}0,01\u{A0}€", TRUE], ["+0,50\u{A0}€", FALSE]], $sheets['written'], 'un reste de moins d\'un euro s\'écrit avec ses centimes et le signe du bourg, moins typographique en charge, plus quand le 64 a été crédité');
		$this->assertEquals('Les rémunérations des associés, créditées à leurs comptes courants, font monter de 800 € ce qui leur est dû. Ensemble, les écritures du 31 mars changent le résultat de -1 500 €.', $sheets['closing']['note']);

		$this->assertEquals('Rémunérations inscrites aux comptes des associés', $sheets['whole']['title'], 'sans reste, la clôture des salaires prend le titre des rémunérations');
		$this->assertEquals(['Son effet sur le résultat', ['Charge, aux comptes 64', '-1 000 €', TRUE]], $sheets['whole']['blocks'][0], 'sans part ni reste sous la charge');
		$this->assertEquals('Créditées aux comptes courants des associés, elles font monter de 1 000 € ce qui leur est dû. Ensemble, les écritures du 31 mars changent le résultat de -1 400 €.', $sheets['whole']['note']);

		$this->assertEquals([
			'Son effet sur le résultat', ['Charge, aux comptes 64', '-1 100 €', TRUE], ['Dont rémunérations inscrites aux comptes des associés', '-500 €', TRUE], ['Dont autres salaires et cotisations', '-600 €', TRUE]
		], $sheets['mixedClosing']['blocks'][0], 'la part est le net au 455 de la pièce, 800 crédités moins 300 débités, et non ce qu\'elle crédite');
		$this->assertEquals('Les rémunérations des associés, créditées à leurs comptes courants, font monter de 500 € ce qui leur est dû. Ensemble, les écritures du 31 mars changent le résultat de -1 500 €.', $sheets['mixedClosing']['note'], 'la clôture des salaires dit le net au 455 de la pièce qui crédite et débite le compte courant, celui de la fiche des associés');
		$this->assertEquals([
			['Comptes débités', FALSE, ['64', 'Rémunérations du personnel', 1100]],
			['Comptes crédités', FALSE, ['45500000', 'Compte courant', 800], ['43100000', 'Sécurité sociale', 200], ['42100000', 'Salaires', 100]],
		], $sheets['closing']['sections'], 'puis les comptes que les écritures du 64 de ce jour débitent et créditent, la paie comprise, pas les seules rémunérations');
		$this->assertEquals([TRUE, TRUE], [str_contains($sheets['penny'][0], '0,40 € sont passés le 31 mars'), str_contains($sheets['penny'][1], '0,60 € sont passés le 31 mars')], 'sans rémunérations, un 64 du dernier jour sous un euro a sa phrase dès qu\'il porte un centime, 0,40 € comme 0,60 €');
		$this->assertTrue(str_contains($sheets['fourty'], '0,40 €'), 'avec des rémunérations, un reste de 0,40 € au 64 a aussi sa phrase dans la note des salaires, avec ses centimes : '.$sheets['fourty']);
		$this->assertEquals([-0.6, 2, TRUE], $sheets['sixty'], 'un reste de 0,60 € s\'écrit avec ses centimes sous la charge du 64 et dans la note des salaires, la même valeur');

		$this->assertEquals([
			['Ce qui en vient', ['Emprunt encaissé dans l\'exercice', '3 000 €', FALSE]],
			['Ce qui y part', ['Sans mouvement de la trésorerie, mars', '-500 €', TRUE]],
			['Ce qui lui est dû, aux comptes 16', ['Au 1er janvier', 'dû 10 000 €', FALSE], ['Au 31 mars', 'dû 12 500 €', FALSE]],
			['Les intérêts, aux comptes 66', ['Sans mouvement de la trésorerie, mars', '-30 €', TRUE]],
		], $sheets['bank']['blocks'], 'l\'emprunt, la baisse sans la trésorerie, la dette et les intérêts restés à régler');
		$this->assertEquals(10000 + 3000 - 500, $sheets['bankAmounts'][2][2], 'l\'emprunt et la baisse refont la dette du dernier jour');
		$this->assertEquals('Un remboursement passé par un compte de liaison (478) baisse la dette sans que la trésorerie bouge.', $sheets['bank']['note']);

		$this->assertEquals(['Dû aux salariés, au compte 421', ['Au 1er janvier', '0 €', FALSE], ['Salaires payés dans l\'exercice', '-300 €', TRUE], ['Salaires passés dans l\'exercice', '+300 €', FALSE], ['Au 31 mars', '0 €', FALSE]], $sheets['staff']['blocks'][2], 'ce qui est dû aux salariés, payé puis passé');
		$this->assertEquals('L\'exercice compte 1 400 € de salaires et cotisations. 800 € sont des rémunérations inscrites le 31 mars aux comptes courants des associés, sans règlement. Elles pèsent sur le résultat et s\'ajoutent à ce qui leur est dû. 300 € sont passés le 31 mars, sans règlement. Un salaire passé sans être payé reste dû aux salariés, jusqu\'à ce que le 421 bouge la banque.', $sheets['staff']['note'], 'la note dit ce que l\'exercice compte de salaires, les rémunérations créditées aux associés, puis le reste du dernier jour, cotisations de la même pièce comprises');
		$this->assertEquals(['Par compte de contrepartie'], array_column($sheets['staff']['sections'], 0), 'la note remplace la section des charges de l\'exercice');

		$this->assertEquals([
			['Ce que le montant compte', ['Achats et services, hors taxes', '180 €', FALSE], ['TVA sur ces achats', '40 €', FALSE], ['Autres comptes réglés aux fournisseurs', '10 €', FALSE], ['Réglé aux fournisseurs, TVA comprise', '230 €', FALSE]],
			['Ce qu\'il ne compte pas', ['Salaires et cotisations réglés', '300 €', FALSE], ['Charges de l\'exercice, hors taxes', '680 €', FALSE]],
		], $sheets['suppliers']['blocks'], 'ce que le montant des charges compte, et ce qu\'il ne compte pas');

		$this->assertEquals(['Ce qui s\'use', ['Dotations aux amortissements, le 31 mars', '-400 €', TRUE]], end($sheets['investments']['blocks']), 'les investissements disent ce qui s\'use');
		$this->assertEquals('Les investissements nommés le sont au mois de leur inscription en comptabilité, pas de leur règlement. L\'usure du matériel et des bâtiments, 400 €, part au résultat sans passer par la trésorerie.', $sheets['investments']['note']);

		$this->assertEquals(['L\'usure de l\'exercice', [['Dans le résultat', ['Dotations (68), le 31 mars', '-400 €', TRUE]]]], [$sheets['wear']['title'], $sheets['wear']['blocks']], 'l\'usure a sa fiche, au dernier jour d\'un exercice clos');
		$this->assertEquals([['Dans le résultat', ['Dotations (68), mars', '-400 €', TRUE]]], $sheets['openWear']['blocks'], 'au mois, dans un exercice ouvert');
		$this->assertEquals([['Dans le résultat', ['Quote-part (747), février', '+30 €', FALSE]]], $sheets['share']['blocks'], 'la quote-part a la sienne');
		$this->assertEquals([FALSE, FALSE, FALSE], $sheets['absent'], 'sans usure dans la charge, ni pour une autre racine, pas de fiche de convoi');

		$this->assertEquals(['Le stock', 'Compté au 1er janvier et au 31 mars. Entre les deux, la comptabilité ne le suit pas.'], [$sheets['stock']['title'], $sheets['stock']['subtitle']]);
		$this->assertEquals([
			['Au hangar', ['Au 1er janvier', '400 €', FALSE], ['Au 31 mars', '500 €', FALSE]],
			['Dans le résultat', ['Variation de la production stockée (71), mars', '+100 €', FALSE]],
		], $sheets['stock']['blocks'], 'le stock au premier et au dernier jour, inventaire compris, et sa variation au résultat');
		$this->assertEquals(['Au hangar', 400, 500], $sheets['stockAmounts'][0], 'au centime, compté au crédit comme les lieux et rendu positif');
		$this->assertEquals($sheets['stock']['blocks'], $sheets['openStock']['blocks'], 'un exercice ouvert compte son dernier jour dans son mois');

		$this->assertEquals([
			['Ce qui en vient', ['TVA remboursée en février', '300 €', FALSE], ['Subventions encaissées', '1 000 €', FALSE]],
			['Ce qui y part', ['Taxes réglées, de janvier à mars', '120 €', FALSE], ['TVA versée', 'aucune en 2026', FALSE]],
			['La subvention d\'investissement, aux comptes 13', ['Au 1er janvier', '0 €', FALSE], ['Encaissé dans l\'exercice', '+1 000 €', FALSE], ['Au 31 mars', '1 000 €', FALSE]],
		], $sheets['state']['blocks'], 'l\'État nomme ses mouvements, les taxes par leur période, et la TVA qu\'on ne lui a pas versée');
		$this->assertEquals('La structure est en crédit de TVA. Elle n\'en verse pas, on lui en rembourse.', $sheets['state']['subtitle'], 'remboursée sans être versée, la TVA est en crédit');
		$this->assertEquals([NULL, ['Ce qui y part', ['Taxes réglées, de janvier à mars', '120 €', FALSE], ['TVA versée', '200 €', FALSE]]], [$sheets['paid']['subtitle'], $sheets['paid']['blocks'][1]], 'versée, elle a son montant, et la structure n\'est plus en crédit');
		$this->assertEquals(['L\'État', NULL, [['Ce qui en vient', ['Subventions encaissées', '0 €', FALSE]], ['Ce qui y part', ['TVA versée', 'aucune en 2026', FALSE]]], [['Par compte de contrepartie', TRUE]]], [$sheets['empty']['title'], $sheets['empty']['subtitle'], $sheets['empty']['blocks'], $sheets['empty']['sections']], 'un État sans mouvement a sa fiche à zéro, comme à la maquette');

	}

	/**
	 * La trésorerie : celle de l'exercice, que le cochon ouvre, celle d'un mois avec ce que chaque lieu y a fait, son jour
	 * le plus bas, et l'exercice entier, que les socles ouvrent.
	 */
	public function testTreasuryLowestAndYear(): void {

		$sheets = $this->run('
			const closed = sheets(true);

			emit({
				pig: read(closed.get("pig")),
				month: read(closed.get("treasury:1")),
				lowest: read(closed.get("lowest")),
				year: read(closed.get("year"))
			});
		');

		$this->assertEquals([
			['Ce qui en vient', ['Au 1er janvier', '2 000 €', FALSE], ['Entrées de l\'exercice', '6 550 €', FALSE]],
			['Ce qui y part', ['Sorties de l\'exercice', '7 400 €', FALSE], ['Au 31 mars', '1 150 €', FALSE]],
		], $sheets['pig']['blocks'], 'l\'ouverture et les entrées, puis les sorties et la fin, qui les refont');
		$this->assertEquals('Au plus bas, 1 100 € le 20 mars.', $sheets['pig']['note']);
		$this->assertEquals([['Au 31 mars, par compte', FALSE, ['51200000', 'Banque', 1049.6], ['53000000', 'Caisse', 100]]], $sheets['pig']['sections'], 'les comptes au dernier jour');

		$this->assertEquals('La trésorerie de février', $sheets['month']['title']);
		$this->assertEquals([
			['Le mois', ['Au début du mois', '7 750 €', FALSE], ['Entrées', '+550 €', FALSE], ['Sorties', '-930 €', TRUE], ['À la fin du mois', '7 370 €', FALSE]],
			['Avec qui', ['Les ventes', '+500 €', FALSE], ['Les charges', '+20 €', FALSE], ['Les investissements', '-900 €', TRUE]],
		], $sheets['month']['blocks'], 'le mois, puis chaque lieu qui a bougé, les plus gros apports d\'abord');

		$this->assertEquals('Le 20 mars, le jour de l\'exercice où il restait le moins.', $sheets['lowest']['subtitle']);
		$this->assertEquals([
			['Ce jour-là', ['En banque et en caisse', '1 100 €', FALSE]],
			['Autour', ['À la fin du mois précédent', '7 370 €', FALSE], ['À la fin du mois', '1 150 €', FALSE]],
		], $sheets['lowest']['blocks'], 'le solde du jour, entre les fins de mois qui l\'entourent');

		$this->assertEquals([
			['Ce qui en vient', ['Produits de l\'exercice, hors taxes', '1 500 €', FALSE], ['Trésorerie au 31 mars', '1 150 €', FALSE]],
			['Ce qui y part', ['Charges de l\'exercice, hors taxes', '680 €', FALSE], ['Résultat', '+820 €', FALSE]],
		], $sheets['year']['blocks'], 'l\'exercice à sa clôture');

	}

	/**
	 * Le quai, une famille, l'étalage et une pile, sur l'exercice : leurs rangs refont leurs totaux.
	 */
	public function testQuayFamilyStallAndPile(): void {

		$sheets = $this->run('
			const closed = sheets(true);
			const quantified = sheets(true);
			quantified.texts.sales.quantities.plants[0] = "42 kg";

			emit({
				quay: read(closed.get("quay")),
				plants: read(closed.get(TownQuay.getKey("plants"))),
				stall: read(closed.get("stall:plants")),
				products: read(closed.get("stall:products")),
				pile: read(closed.get(TownStall.getKey("plants", 0))),
				quantity: read(quantified.get(TownStall.getKey("plants", 0))),
				small: read(closed.get(TownStall.getKey("plants", 2))),
				others: read(closed.get(TownStall.getKey("plants", TownSales.OTHERS)))
			});
		');

		$this->assertEquals([
			['Par famille', ['Semences et plants', '150 €, soit 83 %', FALSE], ['Carburant, électricité, eau', '30 €, soit 17 %', FALSE]],
			['Du hors taxes au réglé', ['Achats et services, hors taxes', '180 €', FALSE], ['TVA sur ces achats', '40 €', FALSE], ['Autres comptes réglés aux fournisseurs', '10 €', FALSE], ['Réglé aux fournisseurs, TVA comprise', '230 €', FALSE]],
		], $sheets['quay']['blocks'], 'les familles et leur part, puis du hors taxes au réglé, que les trois premiers rangs refont');

		$this->assertEquals('150 € hors taxes réglés dans l\'exercice, soit 83 % des achats et des services.', $sheets['plants']['subtitle']);
		$this->assertEquals([['Mois par mois', ['janvier', '200 €', FALSE], ['février', '-50 €', TRUE], ['mars', '0 €', FALSE]]], $sheets['plants']['blocks'], 'un mois remboursé en rouge');
		$this->assertEquals([['Les comptes de la famille', FALSE, ['60112000', 'Plants', 150]]], $sheets['plants']['sections']);

		$this->assertEquals([
			['Par espèce, hors taxes, sur l\'exercice', ['Tomate', '410 €', FALSE], ['Radis', '0 €', FALSE], ['Menthe', '0 €', FALSE], ['Les 2 autres espèces', '15 €', FALSE], ['Total livré', '426 €', FALSE]],
		], $sheets['stall']['blocks'], 'chaque ligne, les autres ensemble et le total');
		$this->assertEquals('Ces ventes sont datées de leur livraison. Le lieu « Les ventes » suit les règlements reçus.', $sheets['stall']['note']);
		$this->assertEquals([
			['Par produit, hors taxes, sur l\'exercice', ['Panier', '-20 €', TRUE], ['Sans produit', '5 €', FALSE], ['Total livré', '-15 €', TRUE]],
		], $sheets['products']['blocks'], 'ce qui n\'a pas de produit à part, et un total sous zéro en rouge');

		$this->assertEquals(['Tomate', 'Au rang 1 des 5 espèces vendues.'], [$sheets['pile']['title'], $sheets['pile']['subtitle']], 'une pile porte le nom et le rang de sa ligne');
		$this->assertEquals([['Sur l\'exercice', ['Ventes livrées, hors taxes', '410 €', FALSE], ['Mois le plus fort, janvier', '260 €', FALSE]]], $sheets['pile']['blocks'], 'sans unité lisible, pas de quantité');
		$this->assertEquals(['Quantité', '42 kg', FALSE], $sheets['quantity']['blocks'][0][2], 'la quantité, quand la ligne a son unité');
		$this->assertEquals([['Sur l\'exercice', ['Ventes livrées, hors taxes', '0 €', FALSE]]], $sheets['small']['blocks'], 'un mois le plus fort sous 50 centimes ne se dit pas');
		$this->assertEquals([['Sur l\'exercice', ['Ventes livrées, hors taxes', '15 €', FALSE], ['Part des ventes des espèces', '4 %', FALSE]]], $sheets['others']['blocks'], 'les autres, ensemble, et leur part');

	}

	/**
	 * Une écriture du dernier jour, la présidente et la remorque.
	 */
	public function testClosingPresidentAndTrailer(): void {

		$sheets = $this->run('
			const closed = sheets(true);

			// Un exercice dont les immobilisations ne sont pas des équipements, si bien que le tracteur ne rapporte rien
			const untooled = sheets(true);
			untooled.payload.assets = untooled.payload.assets.filter(({ equipment }) => equipment === false);

			emit({
				closing: read(closed.get("closing:68")),
				president: read(closed.get("president")),
				trailer: read(closed.get("trailer")),
				untooled: untooled.has("trailer")
			});
		');

		$this->assertEquals(['Amortissements et provisions', 'Une écriture du 31 mars, qui ne déplace pas d\'argent.'], [$sheets['closing']['title'], $sheets['closing']['subtitle']]);
		$this->assertEquals([['Son effet sur le résultat', ['Charge, aux comptes 68', '-400 €', TRUE]]], $sheets['closing']['blocks'], 'ce que la classe change au résultat');
		$this->assertEquals('Ensemble, les écritures du 31 mars changent le résultat de -400 €.', $sheets['closing']['note']);

		$this->assertEquals(['La présidente de la République', NULL, []], [$sheets['president']['title'], $sheets['president']['subtitle'], $sheets['president']['blocks']], 'la fiche de la présidente, son titre seul');

		$this->assertEquals([['Ce qui arrive', ['Matériel', '1 000 €', FALSE]]], $sheets['trailer']['blocks'], 'la remorque livre l\'équipement, pas ce qui n\'en est pas un, une ligne par compte du plan');
		$this->assertFalse($sheets['untooled'], 'sans équipement dans l\'exercice, la remorque n\'a pas de fiche');

	}

	/**
	 * Le repli d'une section : les huit premiers comptes, la suite sous son nombre et sa somme, au singulier pour un seul
	 * compte, puis le total de tous, que n'a pas une section d'un compte.
	 */
	public function testSectionFolds(): void {

		$folds = $this->run('
			const sheet = sheets(true);
			const items = count => Array.from({ length: count }, (value, index) => ({ account: String(60100000 + index), label: "Compte "+ index, amount: index + 1 }));
			const fold = count => {
				const { visible, more, total } = sheet.getFold({ title: "Comptes", items: items(count) });
				return [visible.length, (more === null) ? null : [more.count, more.plural, more.amount, more.items.length], total];
			};

			emit({ one: fold(1), eight: fold(8), nine: fold(9), ten: fold(10) });
		');

		$this->assertEquals([1, NULL, NULL], $folds['one'], 'un seul compte, ni repli ni total');
		$this->assertEquals([8, NULL, ['count' => 8, 'amount' => 36]], $folds['eight'], 'huit comptes tiennent sans repli, avec leur total');
		$this->assertEquals([8, [1, FALSE, 9, 1], ['count' => 9, 'amount' => 45]], $folds['nine'], 'le neuvième se replie seul, au singulier');
		$this->assertEquals([8, [2, TRUE, 19, 2], ['count' => 10, 'amount' => 55]], $folds['ten'], 'deux repliés, au pluriel, sous leur somme, et le total de tous');

	}

	/**
	 * La charge d'un exercice de trois mois, de janvier à mars, ses mots tels que la page les écrit, et `sheets(closed,
	 * { assets, sales, leaked, gapped, paid, refunded, mixed, alone })`, qui monte `TownSheet` sur ses lecteurs comme `TownScene` le fait. `read()`
	 * rend une fiche en tableaux, ses montants en espaces simples.
	 */
	private function run(string $scenario): array {

		$payloads = [];

		foreach([TRUE, FALSE] as $closed) {
			foreach([TRUE, FALSE] as $assets) {
				foreach([TRUE, FALSE] as $sales) {
					$payloads[(int)$closed.(int)$assets.(int)$sales] = $this->getPayload($closed, $assets, $sales);
				}
			}
		}

		// `getTexts()` est protégée : la page ne la lit que par `get()`, qui demande une paire cuite
		$ui = new class extends TownUi {
			public function readTexts(array $payload): array {
				return $this->getTexts(new \structure\Structure(['name' => 'La Bergerie']), $payload, new \Collection());
			}
		};

		// Les mots d'une charge close nomment aussi la classe que le décor `gapped` ajoute au dernier jour, comme la page nomme
		// chaque classe de ce jour
		$texts = array_map(fn(array $payload) => $ui->readTexts(array_key_exists('closing', $payload) ? array_replace_recursive($payload, ['result' => ['lastDay' => [...$payload['result']['lastDay'], ...$this->getGaps()['lastDay']]]]) : $payload), $payloads);

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			const { readFileSync } = require("node:fs");
			const vm = require("node:vm");

			const files = ["framework/util/static/js/number.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townLedger.js", "accounting/town/static/js/townSheet.js"];
			const source = files.map(file => readFileSync(directory + "/" + file).toString("utf8")).join("\n");
			const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, documentElement: { lang: "fr" } }, console, matchMedia: () => ({ matches: false }), URLSearchParams, Intl });
			const { TownScene, TownTreasury, TownFlows, TownResult, TownPurchases, TownSales, TownSheet, TownQuay, TownStall, TownClosingCard } = vm.runInContext(source + "\n;({ TownScene, TownTreasury, TownFlows, TownResult, TownPurchases, TownSales, TownSheet, TownQuay, TownStall, TownClosingCard })", context);

			const payloads = '.json_encode($payloads).';
			const texts = '.json_encode($texts, JSON_UNESCAPED_UNICODE).';

			const gaps = '.json_encode($this->getGaps()).';

			const sheets = (closed, { assets = true, sales = true, leaked = false, gapped = false, grouped = false, spread = false, half = false, penny = null, paid = false, refunded = false, mixed = false, alone = null } = {}) => {

				const key = String(Number(closed)) + Number(assets) + Number(sales);
				const payload = structuredClone(payloads[key]);

				// Ce qui s écrit sans argent à la banque, aux salaires et dans le résultat (`getGaps()`). Le dernier jour d un
				// exercice ouvert reste dans son mois
				if(gapped) {
					Object.assign(payload.places, structuredClone(gaps.places));
					payload.result.accounts.push(...structuredClone(gaps.accounts));
					for(const [root, { opening, months, lastDay }] of Object.entries(gaps.balances)) {
						payload.balances[root] = closed ? { opening, months: [...months], lastDay } : { opening, months: months.map((amount, month) => amount + ((month === months.length - 1) ? lastDay : 0)) };
					}
					if(closed) {
						payload.result.lastDay.push(...structuredClone(gaps.lastDay));
						payload.result.remunerations = structuredClone(gaps.remunerations);
						payload.result.staff = structuredClone(gaps.staff);
					}
				}

				// Une pièce de rémunération seule, 1 000 € au 64 et au 455, et le 64 du dernier jour porté à `alone`, sans la paie
				// de 100 € : au-dessus, une autre paie passée le même jour, en dessous, un 64 crédité ce jour-là, la pièce
				// gardant son débit de 1 000 €
				if(alone !== null) {
					Object.assign(payload.result.lastDay.find(({ class: number }) => number === "64"), { debit: Math.max(alone, 1000), credit: Math.max(1000 - alone, 0) });
					// La paie de l autre pièce, au-dessus, ou ce qu une autre pièce reprend au 64, en dessous
					payload.result.staff = (alone >= 1000) ? {
						debited: [{ account: "64", label: "Rémunérations du personnel", amount: alone }],
						credited: [{ account: "45500000", label: "Compte courant", amount: 1000 }, { account: "42100000", label: "Salaires", amount: alone - 1000 }]
					} : {
						debited: [{ account: "64", label: "Rémunérations du personnel", amount: 1000 }, { account: "42100000", label: "Salaires", amount: 1000 - alone }],
						credited: [{ account: "45500000", label: "Compte courant", amount: 1000 }, { account: "64", label: "Rémunérations du personnel", amount: 1000 - alone }]
					};
					payload.balances["455"].lastDay = 150 + 1000;
					payload.result.remunerations = {
						amount: 1000,
						debited: [{ account: "64", label: "Rémunérations du personnel", amount: 1000 }],
						credited: [{ account: "45500000", label: "Compte courant", amount: 1000 }]
					};
				}

				// Une TVA versée à l État, qui ôte à la structure son crédit de TVA
				if(paid) {
					payload.places.state.push({ account: "44551000", label: "TVA à décaisser", in: [0, 0, 0], out: [0, 0, 200] });
				}

				// Du capital rendu par la trésorerie, que les associés reçoivent comme un remboursement
				if(refunded) {
					payload.places.associates.push({ account: "10130000", label: "Capital", in: [0, 0, 0], out: [300, 0, 0] });
				}

				// Une pièce de rémunération qui crédite 800 € et débite 300 € au même compte courant : la charge en porte le net
				// (`TownLib::getRemunerations()`), comme le solde du dernier jour, qui garde les 150 € de frais avancés
				if(mixed) {
					payload.balances["455"].lastDay = 650;
					payload.result.remunerations = {
						amount: 500,
						debited: [{ account: "45500000", label: "Compte courant", amount: 300 }, { account: "64", label: "Rémunérations du personnel", amount: 1000 }],
						credited: [{ account: "43100000", label: "Sécurité sociale", amount: 500 }, { account: "45500000", label: "Compte courant", amount: 800 }]
					};
					payload.result.staff = {
						debited: [{ account: "45500000", label: "Compte courant", amount: 300 }, { account: "64", label: "Rémunérations du personnel", amount: 1100 }],
						credited: [{ account: "43100000", label: "Sécurité sociale", amount: 500 }, { account: "45500000", label: "Compte courant", amount: 800 }, { account: "42100000", label: "Salaires", amount: 100 }]
					};
				}

				// Un 64 du dernier jour de `penny` euros, sans rémunération des associés
				if(penny !== null) {
					payload.result.lastDay.push({ class: "64", label: "", debit: penny, credit: 0 });
				}

				// Deux classes du dernier jour sous le seuil de la carte à côté du 68, qui forment sa ligne « Autres écritures » :
				// −300,40 € et −0,45 €, qui font −300,85 €
				if(grouped) {
					payload.result.lastDay = [
						{ class: "68", label: "", debit: 1200.4, credit: 0 },
						{ class: "65", label: "", debit: 300.4, credit: 0 },
						{ class: "62", label: "", debit: 0.45, credit: 0 }
					];
				}

				// Deux classes sous le seuil qui font −300,55 €, que la carte écrit −300 au plus fort reste, quand leur arrondi seul
				// ferait −301
				if(spread) {
					payload.result.lastDay = [
						{ class: "68", label: "", debit: 2400.2, credit: 0 },
						{ class: "70", label: "", debit: 0, credit: 1200.3 },
						{ class: "65", label: "", debit: 200.3, credit: 0 },
						{ class: "62", label: "", debit: 100.25, credit: 0 }
					];
				}

				// Des écritures qui font 479,50 € tout juste, que la somme des flottants rend 479,4999…
				if(half) {
					payload.result.lastDay = [
						{ class: "68", label: "", debit: 1000.1, credit: 0 },
						{ class: "70", label: "", debit: 0, credit: 1479.6 }
					];
				}

				// Les écritures du dernier jour, que seule une charge close porte (`TownLib::getPayload()`), posées sur une ouverte
				if(leaked) {
					payload.result.lastDay = payloads["111"].result.lastDay;
				}
				const treasury = new TownTreasury(payload.treasury, TownScene.MONTH, TownScene.COINS_PER_YEAR);

				return new TownSheet({
					payload,
					texts: structuredClone(texts[key]),
					format: TownScene.getFormat({}),
					signed: TownScene.getFormat({ signDisplay: "exceptZero" }),
					treasury,
					flows: new TownFlows(payload.places, treasury, payload.balances),
					result: new TownResult(payload.result, TownScene.MONTH),
					purchases: new TownPurchases(payload.places[TownPurchases.PLACE] ?? [], treasury),
					sales: new TownSales(payload.sales ?? null, treasury)
				});

			};

			// Ce que les comptes 64 d une section de la clôture des salaires y portent
			const staffOf = section => section.items.filter(({ account }) => account.startsWith("64")).reduce((total, { amount }) => total + amount, 0);

			// La branche de la clôture des salaires d une charge, en donnée, et ses sections qui refont l effet du 64
			const branch = sheet => {
				const { remunerated, rest, whole } = sheet.getStaffShare();
				const closing = sheet.get("closing:64");
				return [
					{ remunerated, rest: Math.round(rest * 100) / 100, whole },
					sheet.getClosingClasses()["64"],
					closing.note.startsWith(sheet.words.remunerations.shared.split("{value}")[0]),
					closing.blocks[0].rows.map(({ digits }) => digits),
					cents(staffOf(closing.sections[1]) - staffOf(closing.sections[0])) === cents(sheet.result.getLastDay().find(({ class: number }) => number === "64").effect)
				];
			};

			const plain = text => (text === null) ? null : text.replace(/[  ]/g, " ").replace("−", "-");
			const cents = value => Math.round(value * 100) / 100;

			// Les montants au centime des rangs de chaque bloc, que les rangs d un solde refont
			const amounts = sheet => sheet.blocks.map(({ title, rows }) => [title, ...rows.map(({ amount }) => (amount === null) ? null : cents(amount))]);

			const read = sheet => (sheet === null) ? null : {
				title: sheet.title,
				subtitle: plain(sheet.subtitle),
				blocks: sheet.blocks.map(({ title, rows }) => [title, ...rows.map(({ label, value, negative }) => [label, plain(value), negative])]),
				note: plain(sheet.note),
				sections: sheet.sections.map(({ title, items, signed }) => [title, signed, ...items.map(({ account, label, amount }) => [account, label, cents(amount)])])
			};

			'.$scenario.'
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les fiches du bourg');

	}

	/**
	 * Ce que `sheets(closed, { gapped: true })` ajoute à la charge : un emprunt encaissé en janvier, que la banque voit baisser
	 * de 500 € en mars par un compte de liaison, sans la trésorerie, et 50 € d'intérêts de mars dont 20 € seulement sont
	 * réglés ; un salaire de janvier passé au 421 et payé dans le mois ; 500 € de capital apportés en février par la
	 * trésorerie et 200 € de capital passés en février sans argent ;
	 * 400 € de dotations le dernier jour et 30 € de quote-part de subvention en février ; un stock de 400 € au 1er janvier,
	 * 500 € à l'inventaire ; l'État qui rembourse de la TVA, verse une subvention et prélève des taxes. Le dernier jour d'un
	 * exercice clos passe 1 100 € de salaires, dont 1 000 € de rémunérations inscrites aux comptes des associés.
	 */
	private function getGaps(): array {

		return [
			'places' => [
				'bank' => [
					['account' => '16400000', 'label' => 'Emprunt', 'in' => [3000, 0, 0], 'out' => [0, 0, 0]],
					['account' => '66110000', 'label' => 'Intérêts', 'in' => [0, 0, 0], 'out' => [0, 0, 20]],
				],
				'staff' => [['account' => '42100000', 'label' => 'Salaires', 'in' => [0, 0, 0], 'out' => [300, 0, 0]]],
				'associates' => [
					['account' => '45500000', 'label' => 'Compte courant', 'in' => [5000, 0, 0], 'out' => [0, 0, 6200.4]],
					['account' => '10130000', 'label' => 'Capital', 'in' => [0, 500, 0], 'out' => [0, 0, 0]],
				],
				'state' => [
					['account' => '44583000', 'label' => 'Remboursement de TVA', 'in' => [0, 300, 0], 'out' => [0, 0, 0]],
					['account' => '13100000', 'label' => 'Subvention', 'in' => [1000, 0, 0], 'out' => [0, 0, 0]],
					['account' => '63510000', 'label' => 'Taxes', 'in' => [0, 0, 0], 'out' => [50, 0, 70]],
				],
			],
			'accounts' => [
				['account' => '64100000', 'label' => 'Salaires', 'months' => [300, 0, 1100]],
				['account' => '66110000', 'label' => 'Intérêts', 'months' => [0, 0, 50]],
				['account' => '71300000', 'label' => 'Variation de la production stockée', 'months' => [0, 0, 100]],
			],
			'lastDay' => [['class' => '64', 'label' => '', 'debit' => 1100, 'credit' => 0]],
			'remunerations' => [
				'amount' => 800,
				'debited' => [['account' => '64', 'label' => 'Rémunérations du personnel', 'amount' => 1000]],
				'credited' => [
					['account' => '43100000', 'label' => 'Sécurité sociale', 'amount' => 200],
					['account' => '45500000', 'label' => 'Compte courant', 'amount' => 800],
				],
			],
			// Les écritures du 64 de ce jour : la pièce des rémunérations et une paie de 100 € au 421
			'staff' => [
				'debited' => [['account' => '64', 'label' => 'Rémunérations du personnel', 'amount' => 1100]],
				'credited' => [
					['account' => '43100000', 'label' => 'Sécurité sociale', 'amount' => 200],
					['account' => '45500000', 'label' => 'Compte courant', 'amount' => 800],
					['account' => '42100000', 'label' => 'Salaires', 'amount' => 100],
				],
			],
			'balances' => [
				// Le dernier jour du compte courant porte les 150 € de frais avancés de la charge close et les 800 € de
				// rémunérations ci-dessus
				'455' => ['opening' => 800, 'months' => [0, 0, 0], 'lastDay' => 950],
				'16' => ['opening' => 10000, 'months' => [0, 0, -500], 'lastDay' => 0],
				'101' => ['opening' => 1000, 'months' => [0, 200, 0], 'lastDay' => 0],
				'421' => ['opening' => 0, 'months' => [300, 0, 0], 'lastDay' => 0],
				'68' => ['opening' => 0, 'months' => [0, 0, 0], 'lastDay' => -400],
				'747' => ['opening' => 0, 'months' => [0, 30, 0], 'lastDay' => 0],
				'3' => ['opening' => -400, 'months' => [0, 0, 0], 'lastDay' => -100],
			],
		];

	}

	/**
	 * Une charge de `TownLib::getPayload()` écrite à la main, réduite à ce que les fiches et les mots de la page lisent :
	 * un apport des associés en janvier qu'ils reprennent avec plus en mars, des ventes, des achats remboursés en février,
	 * une serre et un motoculteur. `closed` y met la clôture et les écritures du dernier jour, dont 150 € de frais avancés
	 * par les associés, `assets` les fiches
	 * d'immobilisation, `sales` les ventes livrées.
	 */
	private function getPayload(bool $closed, bool $assets, bool $sales): array {

		$payload = [
			'financialYear' => ['start' => '2026-01-01', 'end' => '2026-03-31', 'last' => '2026-03-31', 'months' => ['2026-01', '2026-02', '2026-03']],
			'places' => [
				'associates' => [['account' => '45500000', 'label' => 'Compte courant', 'in' => [5000, 0, 0], 'out' => [0, 0, 6200.4]]],
				'customers' => [['account' => '41100000', 'label' => 'Clients', 'in' => [1000, 500, 0], 'out' => [0, 0, 20]]],
				'suppliers' => [
					['account' => '44566000', 'label' => 'TVA', 'family' => NULL, 'in' => [0, 0, 0], 'out' => [40, 0, 0]],
					['account' => '60112000', 'label' => 'Plants', 'family' => 'plants', 'in' => [0, 50, 0], 'out' => [200, 0, 0]],
					['account' => '60610000', 'label' => 'Eau', 'family' => 'energy', 'in' => [0, 0, 0], 'out' => [0, 30, 0]],
					['account' => '65100000', 'label' => 'Redevances', 'family' => NULL, 'in' => [0, 0, 0], 'out' => [10, 0, 0]],
				],
				'investments' => [['account' => '21540000', 'label' => 'Matériel', 'in' => [0, 0, 0], 'out' => [0, 900, 0]]],
			],
			'balances' => [
				'455' => ['opening' => 800, 'months' => [0, 0, 0]],
				'101' => ['opening' => 1000, 'months' => [0, 0, 0]],
				'13' => ['opening' => 0, 'months' => [0, 0, 0]],
			],
			'treasury' => [
				'opening' => 2000,
				'in' => [6000, 550, 0],
				'out' => [250, 930, 6220.4],
				'balance' => [7750, 7370, 1149.6],
				'lowest' => ['date' => '2026-03-20', 'balance' => 1100],
				'accounts' => [
					['account' => '51200000', 'label' => 'Banque', 'opening' => 1900, 'months' => [7650, 7270, 1049.6]],
					['account' => '53000000', 'label' => 'Caisse', 'opening' => 100, 'months' => [100, 100, 100]],
				],
			],
			'result' => [
				'income' => [1000, 500, 0],
				'expense' => [250, 30, 400],
				'accounts' => [
					['account' => '70100000', 'label' => 'Ventes de légumes', 'months' => [900, 500, 0]],
					['account' => '70600000', 'label' => 'Prestations', 'months' => [100, 0, 0]],
					['account' => '60112000', 'label' => 'Plants', 'months' => [200, -50, 0]],
					['account' => '60610000', 'label' => 'Eau', 'months' => [0, 30, 0]],
					['account' => '65100000', 'label' => 'Redevances', 'months' => [50, 50, 0]],
					['account' => '68110000', 'label' => 'Dotations', 'months' => [0, 0, 400]],
				],
			],
		];

		if($closed) {
			$payload['closing'] = ['date' => '2026-03-31'];
			$payload['result']['lastDay'] = [['class' => '68', 'label' => '', 'debit' => 400, 'credit' => 0]];
			$payload['balances']['455']['lastDay'] = 150;
			$payload['result']['remunerations'] = ['amount' => 0, 'debited' => [], 'credited' => []];
		}

		if($assets) {
			$payload['assets'] = [
				['month' => 1, 'label' => 'Matériel', 'value' => 900, 'equipment' => TRUE],
				['month' => 0, 'label' => 'Logiciels', 'value' => 450.4, 'equipment' => FALSE],
				['month' => 2, 'label' => 'Matériel', 'value' => 100.3, 'equipment' => TRUE],
			];
		}

		if($sales) {
			$payload['sales'] = [
				'plants' => [
					'total' => [270.6, 0.3, 154.6],
					'top' => [
						['name' => 'Tomate', 'fqn' => 'tomate', 'months' => [260, 0, 150], 'unit' => NULL, 'quantity' => 0],
						['name' => 'Radis', 'fqn' => NULL, 'months' => [0.4, 0.3, -0.4], 'unit' => NULL, 'quantity' => 0],
						['name' => 'Menthe', 'fqn' => NULL, 'months' => [0.2, 0, 0], 'unit' => NULL, 'quantity' => 0],
					],
					'others' => ['count' => 2, 'months' => [10, 0, 5]],
					'none' => [0, 0, 0],
				],
				'products' => [
					'total' => [55, 0, -70],
					'top' => [['name' => 'Panier', 'fqn' => NULL, 'vignette' => NULL, 'months' => [50, 0, -70], 'unit' => NULL, 'quantity' => 0]],
					'others' => ['count' => 0, 'months' => [0, 0, 0]],
					'none' => [5, 0, 0],
				],
			];
		}

		return $payload;

	}

}
?>
