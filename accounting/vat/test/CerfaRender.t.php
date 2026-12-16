<?php
namespace vat;

/**
 * Rendu des formulaires : chaque millésime doit produire ses propres cases.
 *
 * Les tests de formules ne voient que le calcul ; celui-ci vérifie ce que l'utilisateur a
 * réellement sous les yeux — une case retirée d'un millésime ne doit plus être saisissable, une
 * case ajoutée doit l'être.
 *
 * Lancement : dev/test package=vat file=CerfaRender
 */
class CerfaRenderTest extends \Test {

	/**
	 * Rend le formulaire complet hors de son contexte web : l'UI n'a besoin que de ses propriétés
	 * de rendu, que l'on injecte ici à la place de CerfaUi::getCerfa().
	 */
	private function render(string $class, int $year, array $data = []): string {

		$ui = new $class(0);

		return (function() use ($year, $data) {

			$this->form = new \util\FormUi();
			$this->data = $data;
			$this->attributes = [];
			$this->year = $year;
			$this->lastYear = $year - 1;
			$this->isDisabled = FALSE;
			// Une structure de métropole : l'adresse dit si les lignes des DOM sont pré-remplies
			$this->eStructure = new \structure\Structure(['id' => 1, 'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '75001']);
			$this->eDeclaration = new Declaration(['from' => $year.'-01-01', 'to' => $year.'-01-31']);
			$this->vatParameters = ['from' => $year.'-01-01', 'to' => $year.'-01-31', 'limit' => $year.'-02-24', 'withdrawals' => ['isIndividual' => FALSE, 'isGaec' => FALSE, 'pieces' => []]];

			return $this->getFrames();

		})->call($ui);

	}

	private function hasField(string $html, string $field): bool {

		return str_contains($html, 'name="'.$field.'"');

	}

	/**
	 * La balise complète d'un champ, quel que soit l'ordre de ses attributs.
	 */
	private function field(string $html, string $field): string {

		return (preg_match('#<input[^>]*name="'.preg_quote($field, '#').'"[^>]*>#', $html, $matches) === 1) ? $matches[0] : '';

	}

	private function fieldValue(string $html, string $field): ?string {

		$input = $this->field($html, $field);

		return (preg_match('#value="([^"]*)"#', $input, $matches) === 1) ? $matches[1] : NULL;

	}

	private function fieldType(string $html, string $field): ?string {

		$input = $this->field($html, $field);

		return (preg_match('#type="([^"]*)"#', $input, $matches) === 1) ? $matches[1] : NULL;

	}

	public function testCa3_2025Renders(): void {

		$html = $this->render(Ca3_2025Ui::class, 2025);

		$this->assertEquals(TRUE, strlen($html) > 10000, 'formulaire rendu');
		$this->assertEquals(TRUE, $this->hasField($html, '4315'), 'ligne 62 - rente infra-marginale');
		$this->assertEquals(TRUE, $this->hasField($html, '4324'), 'ligne 66 - transport aérien en Corse');
		$this->assertEquals(TRUE, $this->hasField($html, '4277'), 'ligne 115 - recettes du réseau autoroutier');
		$this->assertEquals(TRUE, $this->hasField($html, '4283'), 'ligne 111 - CSG machines à sous');
		$this->assertEquals(FALSE, $this->hasField($html, '4340'), 'ligne 130 - pas encore de taxe petits colis');

		// Ligne 81 - un parc éolien par ligne, sur le modèle des lignes 121 et 128
		$this->assertEquals(TRUE, $this->hasField($html, '4244-label[0]'), 'ligne 81 - nom du premier parc');
		$this->assertEquals(TRUE, $this->hasField($html, '4244-amount[3]'), 'ligne 81 - quatre parcs');
		$this->assertEquals(TRUE, $this->hasField($html, '4244'), 'ligne 81 - total');

	}

	public function testCa3_2026Renders(): void {

		$html = $this->render(Ca3_2026Ui::class, 2026);

		$this->assertEquals(TRUE, strlen($html) > 10000, 'formulaire rendu');
		$this->assertEquals(TRUE, $this->hasField($html, '4340'), 'ligne 130 - taxe petits colis');
		$this->assertEquals(TRUE, $this->hasField($html, '4026'), 'ligne 65A - cessation d\'activité');
		$this->assertEquals(TRUE, $this->hasField($html, '4229-base-a'), 'ligne 59 - base ventilée');
		$this->assertEquals(TRUE, $this->hasField($html, '4299-base-b'), 'ligne 60B - base ventilée');
		$this->assertEquals(TRUE, $this->hasField($html, '56a-a2'), 'ligne 56A - deuxième et troisième acomptes');
		$this->assertEquals(TRUE, $this->hasField($html, '4291-code[5]'), 'ligne 121 - six collectivités');
		$this->assertEquals(TRUE, $this->hasField($html, '4293-code[6]'), 'ligne 128 - sept communes');
		$this->assertEquals(TRUE, $this->hasField($html, '4301-d'), 'ligne 131 - quatrième composante de la TSN');

		$this->assertEquals(FALSE, $this->hasField($html, '4315'), 'ligne 62 supprimée');
		$this->assertEquals(FALSE, $this->hasField($html, '4324'), 'ligne 66 supprimée');
		$this->assertEquals(FALSE, $this->hasField($html, '4277'), 'ligne 115 supprimée');
		$this->assertEquals(FALSE, $this->hasField($html, '4283'), 'ligne 111 supprimée');
		$this->assertEquals(FALSE, $this->hasField($html, '4285'), 'ligne 113 supprimée');
		$this->assertEquals(TRUE, str_contains($html, '0,0505'), 'ligne 83 - nouveau taux affiché');

	}

	public function testCa12_2024Renders(): void {

		$html = $this->render(Ca12_2024Ui::class, 2024);

		$this->assertEquals(TRUE, strlen($html) > 10000, 'formulaire rendu');
		$this->assertEquals(TRUE, $this->hasField($html, '4315'), 'ligne 44A - rente infra-marginale');
		$this->assertEquals(TRUE, $this->hasField($html, '4324'), 'ligne 45A - transport aérien en Corse');
		$this->assertEquals(FALSE, $this->hasField($html, '4229-base-a'), 'ligne 42 - base non ventilée');

	}

	public function testCa12_2025Renders(): void {

		$html = $this->render(Ca12_2025Ui::class, 2025);

		$this->assertEquals(TRUE, strlen($html) > 10000, 'formulaire rendu');
		$this->assertEquals(FALSE, $this->hasField($html, '4315'), 'ligne 44A supprimée');
		$this->assertEquals(FALSE, $this->hasField($html, '4324'), 'ligne 45A supprimée');
		$this->assertEquals(TRUE, $this->hasField($html, '4229-base-a'), 'ligne 42 - base ventilée');
		$this->assertEquals(TRUE, $this->hasField($html, '4335-5'), 'ligne 70D - compteurs de flotte');

	}

	public function testCa12aRenders(): void {

		$html = $this->render(Ca12a_2025Ui::class, 2025);

		$this->assertEquals(TRUE, strlen($html) > 5000, 'formulaire rendu');
		$this->assertEquals(TRUE, $this->hasField($html, 'ZB'), 'gazole non routier agricole');

	}

	/**
	 * Case « néant » (0010) : portée par la CA3 et le 3517-S, absente du 3517-AGR.
	 */
	public function testEmptyDeclarationBox(): void {

		foreach([[Ca3_2025Ui::class, 2025], [Ca3_2026Ui::class, 2026], [Ca12_2024Ui::class, 2024], [Ca12_2025Ui::class, 2025]] as [$class, $year]) {
			$this->assertEquals(TRUE, $this->hasField($this->render($class, $year), '0010'), $class.' - case néant');
		}

		$this->assertEquals(FALSE, $this->hasField($this->render(Ca12a_2025Ui::class, 2025), '0010'), 'le 3517-AGR n\'a pas de case néant');

	}

	/**
	 * L'onglet de contrôle signale les acquisitions intracommunautaires de biens quand la structure
	 * déclare au régime simplifié : le 3517-S n'a pas de ligne pour les accueillir.
	 */
	public function testIntracomGoodsNotice(): void {

		$ui = new VatUi();

		$notice = (fn() => $this->getIntracomGoodsNotice(TRUE))->call($ui);
		$silent = (fn() => $this->getIntracomGoodsNotice(FALSE))->call($ui);

		$this->assertEquals(TRUE, str_contains($notice, 'util-card-accent-danger'), 'alerte rendue');
		$this->assertEquals(TRUE, str_contains($notice, 'régime simplifié'), 'régime nommé');
		$this->assertEquals('', $silent, 'rien à signaler hors régime simplifié');

	}

	/**
	 * Les noms de champs internes n'ont rien à faire dans la colonne des codes de télédéclaration :
	 * l'utilisateur y lit les codes du CERFA, pas ceux du logiciel.
	 */
	public function testInternalFieldNamesAreNotShown(): void {

		foreach([[Ca3_2026Ui::class, 2026], [Ca12_2025Ui::class, 2025], [Ca12a_2025Ui::class, 2025]] as [$class, $year]) {

			$html = $this->render($class, $year);

			preg_match_all('#<td class="vat-cerfa-identifier">([^<]+)</td>#', $html, $matches);

			$wrong = array_values(array_filter(
				array_unique($matches[1]),
				fn($identifier) => preg_match('/^(\d{4}|[a-z0-9]{1,3})$/i', trim($identifier)) === 0
			));

			$this->assertEquals([], $wrong, $class.' - codes affichés');

		}

	}

	/**
	 * Les lignes répétées se relisent depuis le tableau que PHP construit à partir de
	 * `propriete[<index>]`, et non sous une clé littérale qui n'existe jamais.
	 *
	 * La saisie était bien enregistrée et bien totalisée, mais le formulaire la réaffichait vide :
	 * l'utilisateur ressaisissait le détail par collectivité à chaque ouverture.
	 */
	public function testIndexedFieldsAreReadBack(): void {

		$data = [
			'4291-code' => ['2A004'],
			'4291-amount' => [111],
			'4293-code' => ['01004'],
			'4293-quantity' => [22],
			'4293-amount' => [333],
			'4301-siren' => ['123456789'],
			'4301-denomination' => ['SARL Exemple'],
			'4301-amount' => [444],
		];

		foreach([[Ca3_2025Ui::class, 2025], [Ca3_2026Ui::class, 2026]] as [$class, $year]) {

			$html = $this->render($class, $year, $data);

			foreach($data as $field => $values) {
				$this->assertEquals((string)$values[0], $this->fieldValue($html, $field.'[0]'), $class.' - '.$field.' relu');
			}

		}

		// Le 3517-S porte les deux mêmes tableaux, lignes 84 et 92
		$html = $this->render(Ca12_2024Ui::class, 2024, $data);

		$this->assertEquals('2A004', $this->fieldValue($html, '4291-code[0]'), '3517-S ligne 84 - code relu');
		$this->assertEquals('333', $this->fieldValue($html, '4293-amount[0]'), '3517-S ligne 92 - montant relu');

	}

	/**
	 * Ligne 30 du 3517-S : les deux versements se relisent dans le tableau que PHP construit à partir
	 * de `deposit[<index>][<colonne>]`, comme les lignes répétées ci-dessus.
	 *
	 * Lus sous une clé littérale à crochets, les quatre montants revenaient à zéro à chaque ouverture
	 * alors que le total, lui, s'affichait juste — un tableau incohérent à l'écran, et des acomptes
	 * perdus au premier réenregistrement, qui gonflait d'autant le solde dû de la ligne 33.
	 *
	 * Les deux cases de total gardent leur clé littérale : c'est le calcul qui la produit, pas le
	 * formulaire.
	 */
	public function testDepositsAreReadBack(): void {

		$input = ['deposit' => [
			0 => ['paid' => 300, 'not-paid' => 50],
			1 => ['paid' => 400, 'not-paid' => 0],
		]];

		foreach([[Ca12_2024Lib::class, Ca12_2024Ui::class, 2024], [Ca12_2025Lib::class, Ca12_2025Ui::class, 2025]] as [$lib, $ui, $year]) {

			/** @var class-string<CerfaLib> $lib */
			$data = $lib::compute([
				'vatZone' => \product\ProductSetting::VAT_ZONE_FR,
				'vatReversal' => 0.0,
				'cashLedgerSaleTax' => 0.0,
				'refundMinimum' => VatSetting::REFUND_MINIMUM_ANNUAL,
				// Retraits passés au journal, puis apports et retraits que seule leur fiche porte (RawLib::assetInKindFromSheet())
				'assetWithdrawal' => ['base' => [], 'tax' => []],
				'selfConsumption' => ['base' => [], 'tax' => []],
				'assetInKindSheet' => [
					\asset\Asset::CONTRIBUTION => ['base' => [], 'tax' => []],
					\asset\Asset::WITHDRAWAL => ['base' => [], 'tax' => []],
				],
			], $input, 0);

			$this->assertEquals(750.0, $data['0018'], $year.' - ligne 30 : total des acomptes');

			$html = $this->render($ui, $year, $data);

			$this->assertEquals('300', $this->fieldValue($html, 'deposit[0][paid]'), $year.' - acompte 1 payé');
			$this->assertEquals('50', $this->fieldValue($html, 'deposit[0][not-paid]'), $year.' - acompte 1 restant dû');
			$this->assertEquals('400', $this->fieldValue($html, 'deposit[1][paid]'), $year.' - acompte 2 payé');
			$this->assertEquals('700', $this->fieldValue($html, 'deposit[total][paid]'), $year.' - Tot. 1');
			$this->assertEquals('50', $this->fieldValue($html, 'deposit[total][not-paid]'), $year.' - Tot. 2');

		}

	}

	/**
	 * Un identifiant n'est pas un nombre : code INSEE à zéro initial (01004) ou corse (2A004), SIREN,
	 * dénomination sociale. Une case numérique les mutile ou les refuse.
	 */
	public function testIdentifiersAreTextFields(): void {

		$html = $this->render(Ca3_2025Ui::class, 2025);

		foreach(['4291-code[0]', '4293-code[0]', '4301-siren[0]', '4301-denomination[0]'] as $field) {
			$this->assertEquals('text', $this->fieldType($html, $field), $field.' - saisie libre');
		}

		foreach(['4291-amount[0]', '4293-amount[0]', '4301-amount[0]'] as $field) {
			$this->assertEquals('number', $this->fieldType($html, $field), $field.' - montant');
		}

	}

	/**
	 * Les compteurs déclaratifs sont saisissables, sur tous les formulaires qui les impriment.
	 *
	 * Ils n'entrent dans aucun total — les taxes sur les véhicules se calculent sur les fiches d'aide
	 * de l'administration, les hectolitres et les tonnes relèvent d'un barème — mais ils figurent sur
	 * l'imprimé et sont attendus en télédéclaration. Sans case pour les accueillir, l'utilisateur ne
	 * peut pas reporter sa déclaration telle qu'il l'a déposée.
	 */
	public function testDeclarativeCountersAreEnterable(): void {

		// Ligne 119 : les cinq compteurs de flotte n'arrivent qu'avec le 10960*36
		$html2025 = $this->render(Ca3_2025Ui::class, 2025);
		$html2026 = $this->render(Ca3_2026Ui::class, 2026);

		foreach(range(1, 5) as $index) {
			$this->assertEquals(FALSE, $this->hasField($html2025, '4335-'.$index), 'CA3 2025 - ligne 119 sans compteur');
			$this->assertEquals(TRUE, $this->hasField($html2026, '4335-'.$index), 'CA3 2026 - ligne 119, compteur '.$index);
		}

		// Le 3517-AGR porte les mêmes cadres que ses voisins, compteurs compris
		$agr = $this->render(Ca12a_2025Ui::class, 2025);

		$this->assertEquals(TRUE, $this->hasField($agr, '20A'), '3517-AGR - ligne 20A, coefficient de taxation');

		foreach([
			'4249-number' => 'ligne 53, nombre de tonnes',
			'4250-number' => 'ligne 54, nombre d\'établissements',
			'4294-number' => 'ligne 66, hectolitres',
			'4296-number' => 'ligne 67, hectolitres',
			'4295-number' => 'ligne 68, hectolitres',
			'4313-number' => 'ligne 60C, véhicules exonérés',
		] as $field => $label) {
			$this->assertEquals(TRUE, $this->hasField($agr, $field), '3517-AGR - '.$label);
		}

		foreach(range(1, 5) as $index) {
			$this->assertEquals(TRUE, $this->hasField($agr, '4323-'.$index), '3517-AGR - ligne 60B, compteur '.$index);
			$this->assertEquals(TRUE, $this->hasField($agr, '4335-'.$index), '3517-AGR - ligne 60D, compteur '.$index);
		}

	}

	/**
	 * Largeur, en cellules, de la ligne qui porte un champ donné. Les colspan comptent pour ce qu'ils
	 * valent : c'est la largeur telle que le navigateur la voit.
	 */
	private function rowWidth(string $html, string $field): int {

		if(preg_match('#<tr[^>]*>((?:(?!</tr>).)*name="'.preg_quote($field, '#').'"(?:(?!</tr>).)*)</tr>#s', $html, $row) !== 1) {
			return 0;
		}

		preg_match_all('#<t[dh]([^>]*)>#', $row[1], $cells);

		$width = 0;

		foreach($cells[1] as $attributes) {
			$width += (preg_match('#colspan="(\d+)"#', $attributes, $colspan) === 1) ? (int)$colspan[1] : 1;
		}

		return $width;

	}

	/**
	 * Une ligne ajoutée à un cadre en épouse la largeur.
	 *
	 * Une cellule de trop ou de moins décale toute la colonne des montants sur le reste du cadre, et
	 * le décalage ne se voit pas dans un diff. On compare donc chaque ligne nouvelle à une ligne de
	 * référence du même cadre, plutôt qu'à un nombre écrit à la main qui vieillirait mal.
	 */
	public function testAddedRowsMatchTheirFrameWidth(): void {

		$agr = $this->render(Ca12a_2025Ui::class, 2025);

		// Cadre II - le coefficient de taxation rejoint les lignes de TVA déductible
		$this->assertEquals(
			$this->rowWidth($agr, '0703'),
			$this->rowWidth($agr, '20A'),
			'3517-AGR cadre II - ligne 20A'
		);

		// Cadre IV - lignes à quantité et compteurs de véhicules
		$reference = $this->rowWidth($agr, '4253');

		foreach(['4249-number', '4250-number', '4294-number', '4296-number', '4295-number', '4313-number', '4323-1', '4335-5'] as $field) {
			$this->assertEquals($reference, $this->rowWidth($agr, $field), '3517-AGR cadre IV - '.$field);
		}

		// Annexe 3310-A du millésime 2026 - compteurs de la ligne 119
		$ca3 = $this->render(Ca3_2026Ui::class, 2026);
		$reference = $this->rowWidth($ca3, '4323-1');

		foreach(range(1, 5) as $index) {
			$this->assertEquals($reference, $this->rowWidth($ca3, '4335-'.$index), 'CA3 2026 annexe - compteur 4335-'.$index);
		}

		// Ligne 30 du 3517-S - les totaux d'acomptes fermaient leurs cellules à l'intérieur des div
		$s = $this->render(Ca12_2024Ui::class, 2024);
		$reference = $this->rowWidth($s, 'deposit[0][paid]');

		foreach(['deposit[1][paid]', 'deposit[total][paid]'] as $field) {
			$this->assertEquals($reference, $this->rowWidth($s, $field), '3517-S ligne 30 - '.$field);
		}

		// Ligne TOTAL du cadre des accises, rendue par un fabricant commun aux cinq formulaires
		foreach([Ca3_2025Ui::class => 2025, Ca3_2026Ui::class => 2026, Ca12_2024Ui::class => 2024, Ca12_2025Ui::class => 2025, Ca12a_2025Ui::class => 2025] as $class => $year) {
			$html = $this->render($class, $year);
			// rowWidth() rend 0 sur un champ absent : sans ce contrôle, un cadre disparu passerait 0 = 0
			$this->assertDiffer(0, $this->rowWidth($html, 'X1'), $class.' - accises, cadre rendu');
			$this->assertEquals($this->rowWidth($html, 'X1'), $this->rowWidth($html, 'X4'), $class.' - accises, ligne TOTAL');
		}

	}

	/**
	 * Ligne 131 - le tableau du chiffre d'affaires mondial suit le millésime, comme la taxe.
	 */
	public function testDigitalServicesTurnoverFollowsVersion(): void {

		$html2025 = $this->render(Ca3_2025Ui::class, 2025);

		$this->assertEquals(TRUE, $this->hasField($html2025, '4301-advertising'), '2025 - publicité');
		$this->assertEquals(FALSE, $this->hasField($html2025, '4301-marketplace'), '2025 - pas de places de marché');

		$html2026 = $this->render(Ca3_2026Ui::class, 2026);

		foreach(['4301-marketplace', '4301-relation', '4301-placement', '4301-transmission', '4301-turnover'] as $field) {
			$this->assertEquals(TRUE, $this->hasField($html2026, $field), '2026 - '.$field);
		}

		$this->assertEquals(FALSE, $this->hasField($html2026, '4301-advertising'), '2026 - la ventilation publicité a disparu');

	}

}
?>
