<?php
namespace quotation;

/**
 * L'aperçu des réglages d'un groupe (`ReferenceLib::simulateCommunity()`).
 *
 * Ce qu'elle compose est couvert ailleurs — `applyRatio()`, `getTrimmedMean()` et la
 * pondération dans `Aggregation` et `Boundaries`, le rendu dans `CommunityPreview`.
 * Restaient hors filet les trois décisions qui n'appartiennent qu'à elle, et qui décident
 * de ce que le réseau lit : **la portée de sa lecture**, **le seuil au centime** qui écarte
 * une ligne qui ne bouge pas, et **l'ordre** dans lequel elle rend ce qui reste — dont
 * dépend le plafond de quinze lignes de l'écran, qui coupe par la fin.
 *
 * ⚠️ **Le décor est monté ici et jamais emprunté.** La base de dev est une copie de
 * production rechargée par des commandes mysql : un test appuyé sur la fixture du chantier
 * cesserait de passer au premier rechargement. Tout vit dans la transaction de la méthode.
 *
 * ⚠️ Les deux tables s'écrivent en direct, faute de Lib : `Reference` et `ReferenceDaily`
 * sont des sorties de `computeDay()`, qui les produit par lots depuis un panel entier et
 * n'expose aucune création unitaire. Reconstituer un arrêté complet pour éprouver un tri
 * coûterait plus que ce que le test prouve.
 *
 * ⚠️ Les cotations ne sont pas créées : `simulateCommunity()` ne lit d'elles que leur
 * identifiant, et l'identifiant d'une propriété déléguée **est** la valeur portée par la
 * ligne parente — il est là sans que la ligne visée existe.
 *
 * Lancement : dev/test package=quotation file=CommunitySimulation
 */
class CommunitySimulationTest extends \Test {

	/**
	 * Une date et une zone qui n'appartiennent à rien : la transaction protège la base,
	 * mais un décor qui recouvrirait des lignes réelles rendrait les mesures illisibles
	 * pendant qu'il vit.
	 */
	const DATE = '2020-01-15';
	const COMMUNITY = 999001;

	/**
	 * Une ferme par prix posé, jamais deux fois la même : la clé unique du détail porte
	 * (date, structure, cotation, circuit, niveau, zone), et un compteur remis à zéro à
	 * chaque appel ferait échouer l'insertion au lieu d'ajouter une voix.
	 */
	private int $structureId;

	public function setUp(): void {

		$this->structureId = 990000;

		Reference::model()->beginTransaction();

	}

	public function tearDown(): void {
		Reference::model()->rollBack();
	}

	private function getStructure(): \structure\Structure {
		return new \structure\Structure(['id' => self::COMMUNITY]);
	}

	private function getCommunity(?float $ratio = NULL, int $shareLow = 10, int $shareHigh = 10): \structure\Community {

		return new \structure\Community([
			'quotationTrimLow' => $shareLow,
			'quotationTrimHigh' => $shareHigh,
			'quotationRatioHigh' => $ratio,
			'quotationRatioLow' => $ratio,
		]);

	}

	/**
	 * Une cotation publiée, et le détail par ferme qui l'a produite.
	 *
	 * Le prix publié est passé explicitement plutôt que recalculé : c'est lui que l'aperçu
	 * prend pour référence, et le déduire du même calcul que celui qu'on éprouve rendrait
	 * la comparaison circulaire.
	 */
	private function publish(int $quotationId, float $published, array $prices, array $options = []): void {

		$eReference = new Reference([
			'date' => self::DATE,
			'quotation' => new Quotation(['id' => $quotationId]),
			'type' => $options['type'] ?? Reference::PRIVATE,
			'level' => $options['level'] ?? Reference::COMMUNITY,
			'area' => $options['area'] ?? (string)self::COMMUNITY,
			'organic' => $options['organic'] ?? Reference::ALL,
			'price' => $published,
			'productPrice' => $published,
			'structures' => count($prices),
			'productStructures' => count($prices),
		]);

		Reference::model()->insert($eReference);

		$this->detail($quotationId, $prices, $options);

	}

	private function detail(int $quotationId, array $prices, array $options = []): void {

		foreach($prices as $price) {

			$eReferenceDaily = new ReferenceDaily([
				'date' => $options['dailyDate'] ?? self::DATE,
				'structure' => new \structure\Structure(['id' => $this->structureId++]),
				'quotation' => new Quotation(['id' => $quotationId]),
				'type' => $options['dailyType'] ?? $options['type'] ?? Reference::PRIVATE,
				'level' => $options['dailyLevel'] ?? $options['level'] ?? Reference::COMMUNITY,
				'area' => $options['dailyArea'] ?? $options['area'] ?? (string)self::COMMUNITY,
				'organic' => $options['dailyOrganic'] ?? NULL,
				'active' => $options['active'] ?? FALSE,
				'productPrice' => $price,
			]);

			ReferenceDaily::model()->insert($eReferenceDaily);

		}

	}

	private function getIds(array $rows): array {
		return array_map(fn($row) => $row['eQuotation']['id'], $rows);
	}

	/**
	 * Le témoin ne rend que les cotations dont le prix bouge, et il ne rend rien quand le
	 * réglage ne change rien.
	 *
	 * Le second contrôle est celui qui donne sa valeur au premier : sans lui, une méthode
	 * qui rendrait tout serait aussi verte qu'une méthode juste.
	 */
	public function testOnlyMovedPricesAreListed(): void {

		// Cinq fermes, dont une à dix fois le prix des autres : à cinq valeurs les déciles
		// ne coupent rien, la moyenne publiée porte donc l'aberration.
		$this->publish(999901, 28.00, [10.0, 10.0, 10.0, 10.0, 100.0]);

		// Cinq fermes d'accord entre elles : aucun filtre n'a de prise.
		$this->publish(999902, 4.00, [4.0, 4.0, 4.0, 4.0, 4.0]);

		$eteint = ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(), self::DATE);

		$this->assertEquals([], $eteint, 'filtre éteint : le recalcul retombe sur les prix publiés');

		$allume = ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE);

		$this->assertEquals([999901], $this->getIds($allume), 'seule la cotation aberrante est listée');
		$this->assertEquals(28.00, $allume[0]['before'], 'le prix d\'avant est celui que la base publie');
		$this->assertEquals(10.00, $allume[0]['after'], 'et celui d\'après sort du calcul filtré');
		$this->assertEquals(1, $allume[0]['dropped'], 'la ferme écartée est comptée, sans que son prix soit rendu');
		$this->assertEquals(5, $allume[0]['structures'], 'l\'effectif est celui de la ligne publiée');

	}

	/**
	 * ⚠️ Un prix inchangé ne se liste pas, y compris quand il ne se représente pas
	 * exactement en binaire.
	 *
	 * Le prix publié arrive de la base en chaîne décimale et le recalcul rend un flottant.
	 *
	 * ⚠️ **Ce cas éprouve le comportement, pas le seuil.** Mesuré : remplacer
	 * `abs($after - $before) < 0.005` par une égalité stricte laisse ce fichier vert, et ce
	 * n'est pas un trou du test — les deux formes coïncident tant que `getTrimmedMean()`
	 * arrondit à deux décimales et que la colonne n'en porte pas plus, `round(9.7, 2)` et
	 * `(float) '9.70'` rendant le même double. La tolérance tient pour le jour où l'une des
	 * deux conditions tombera ; ce qui est vérifié ici, c'est qu'un prix identique ne se
	 * liste pas et qu'un centime se liste.
	 */
	public function testAnUnchangedPriceIsNeverListedDespiteRounding(): void {

		// 9,70 et 0,1 ne se représentent pas exactement : c'est le cas qui piège.
		$this->publish(999903, 9.70, [9.7, 9.7, 9.7, 9.7, 9.7]);
		$this->publish(999904, 0.10, [0.1, 0.1, 0.1, 0.1, 0.1]);

		$rows = ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE);

		$this->assertEquals([], $rows, 'deux prix identiques au recalcul, aucune ligne');

		// Le contrôle qui prouve que le seuil sait laisser passer : un centime suffit.
		$this->publish(999905, 9.71, [9.7, 9.7, 9.7, 9.7, 9.7]);

		$this->assertEquals([999905], $this->getIds(ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE)), 'un centime d\'écart est listé');

	}

	/**
	 * Les lignes sortent triées par écart décroissant, et c'est l'écran qui en dépend : il
	 * s'arrête à quinze lignes et coupe par la fin, donc un tri absent ou inversé lui
	 * ferait cacher exactement ce qu'il doit montrer.
	 */
	public function testRowsComeSortedByTheWidestMove(): void {

		// Trois aberrations de tailles différentes : 18,00 · 9,00 · 3,60 d'écart.
		$this->publish(999906, 5.60, [2.0, 2.0, 2.0, 2.0, 20.0]);
		$this->publish(999907, 28.00, [10.0, 10.0, 10.0, 10.0, 100.0]);
		$this->publish(999908, 14.00, [5.0, 5.0, 5.0, 5.0, 50.0]);

		$rows = ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE);

		$this->assertEquals([999907, 999908, 999906], $this->getIds($rows), 'la plus déplacée en premier');

		$ecarts = array_map(fn($row) => round(abs($row['after'] - $row['before']), 2), $rows);

		$this->assertEquals([18.00, 9.00, 3.60], $ecarts, 'et les écarts décroissent');

	}

	/**
	 * ⚠️ La lecture reste dans le groupe, dans son circuit et dans son arrêté.
	 *
	 * C'est la décision la plus silencieuse de la méthode : une ligne d'un autre groupe, du
	 * circuit professionnel ou d'une autre date qui entrerait dans la série ne ferait pas
	 * échouer le calcul, elle rendrait un prix crédible et faux. Chaque leurre porte le même
	 * identifiant de cotation que la ligne légitime, pour qu'un regroupement trop large les
	 * confonde.
	 */
	public function testTheQueryStaysInsideTheGroupItsChannelAndItsDay(): void {

		$this->publish(999909, 28.00, [10.0, 10.0, 10.0, 10.0, 100.0]);

		// Quatre leurres, tous sur la même cotation, aucun ne doit entrer dans la série.
		$this->detail(999909, [1000.0], ['dailyArea' => '999002']);
		$this->detail(999909, [1000.0], ['dailyType' => Reference::PRO]);
		$this->detail(999909, [1000.0], ['dailyLevel' => Reference::REGION, 'dailyArea' => 'RHA']);
		$this->detail(999909, [1000.0], ['dailyDate' => '2020-01-14']);

		$rows = ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE);

		$this->assertEquals([999909], $this->getIds($rows), 'une seule cotation');
		$this->assertEquals(10.00, $rows[0]['after'], 'et les quatre leurres sont restés dehors');
		$this->assertEquals(1, $rows[0]['dropped'], 'sinon les leurres à 1 000 seraient comptés parmi les fermes écartées');

		// Le contrôle qui prouve que les leurres sont atteignables : posé dans la portée, le
		// même prix change tout.
		$this->detail(999909, [1000.0]);

		$avecLeurre = ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE);

		$this->assertDiffer(10.00, $avecLeurre[0]['after'], 'dans la portée, la même ligne déplace le résultat');

	}

	/**
	 * Une cotation publiée par un autre groupe, ou sur un autre circuit, n'apparaît pas dans
	 * l'aperçu de celui-ci : la portée s'applique aussi à la liste des lignes lues.
	 */
	public function testOnlyTheGroupOwnPublishedLinesAreRead(): void {

		$this->publish(999910, 28.00, [10.0, 10.0, 10.0, 10.0, 100.0], ['area' => '999002']);
		$this->publish(999911, 28.00, [10.0, 10.0, 10.0, 10.0, 100.0], ['type' => Reference::PRO]);
		$this->publish(999912, 28.00, [10.0, 10.0, 10.0, 10.0, 100.0], ['organic' => Reference::YES]);

		$rows = ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE);

		$this->assertEquals([], $rows, 'aucune de ces trois lignes n\'appartient à l\'aperçu du groupe');

		// Le contrôle : la même cotation dans la portée est bien rendue.
		$this->publish(999913, 28.00, [10.0, 10.0, 10.0, 10.0, 100.0]);

		$this->assertEquals([999913], $this->getIds(ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE)));

	}

	/**
	 * L'aperçu pondère comme l'agrégation : une ferme active compte deux voix.
	 *
	 * Sans cela le témoin annoncerait un prix que l'arrêté ne produira pas, et le réseau
	 * réglerait son filtre sur un chiffre qui n'existe nulle part.
	 */
	public function testTheSeriesIsWeightedLikeTheAggregation(): void {

		// Deux fermes à 10 €, une active à 40 € : pondérée, la série vaut
		// [10, 10, 40, 40] et sa moyenne 25, donc le 40 tient sous 3 × et reste.
		$this->publish(999914, 25.00, [10.0, 10.0]);
		$this->detail(999914, [40.0], ['active' => TRUE]);

		$this->assertEquals([], ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE), 'la série pondérée retient le prix haut');

		// Le contrôle : la même ferme inactive ne pèse qu'une voix, la moyenne tombe à 20
		// et le prix publié cesse d'être reproduit.
		ReferenceDaily::model()->whereDate(self::DATE)->whereQuotation(new Quotation(['id' => 999914]))->whereProductPrice(40.0)->update(['active' => FALSE]);

		$this->assertDiffer([], ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE), 'sans la double voix, le recalcul diverge');

	}

	/**
	 * Sans détail par ferme, aucune ligne : la cotation est publiée mais rien ne permet de
	 * dire ce qu'un réglage y changerait. C'est le cas d'un arrêté dont le détail est purgé,
	 * et l'aperçu se tait plutôt que d'annoncer une baisse à zéro.
	 */
	public function testAPublishedLineWithoutDetailIsSkipped(): void {

		$eReference = new Reference([
			'date' => self::DATE,
			'quotation' => new Quotation(['id' => 999915]),
			'type' => Reference::PRIVATE,
			'level' => Reference::COMMUNITY,
			'area' => (string)self::COMMUNITY,
			'organic' => Reference::ALL,
			'price' => 12.00,
			'productPrice' => 12.00,
			'structures' => 8,
			'productStructures' => 8,
		]);

		Reference::model()->insert($eReference);

		$this->assertEquals([], ReferenceLib::simulateCommunity($this->getStructure(), $this->getCommunity(3.0), self::DATE), 'aucune série, aucune ligne');

	}

}
?>
