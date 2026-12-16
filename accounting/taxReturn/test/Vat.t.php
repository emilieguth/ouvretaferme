<?php
namespace taxReturn;

/**
 * GA, la TVA collectée de la 2139-B, depuis des déclarations de TVA posées à la main
 * (VatLib::compute()) : aucune requête sur les déclarations.
 *
 * La règle est celle de R75, précisée le 26/09/2026 par le chef de produit : l'autoliquidation sort de
 * GA, les cessions et livraisons à soi-même y restent, et une base autoliquidée qu'on ne peut pas
 * isoler laisse GA à renseigner, sans estimation.
 *
 * Hérite d'AccountingTest pour parcourir les quatre régimes : la tenue n'entre pas dans le calcul,
 * l'assujettissement seulement quand aucune déclaration n'existe.
 *
 * Lancement : dev/test package=taxReturn file=Vat
 */
class VatTest extends \account\AccountingTest {

	private const START = '2025-01-01';
	private const END = '2025-12-31';

	private function declaration(string $cerfa, string $from, string $to, array $data, ?array $collectedData = NULL, bool $hasIntracomGoods = FALSE): array {

		return [
			'id' => NULL,
			'from' => $from,
			'to' => $to,
			'status' => \vat\Declaration::DECLARED,
			'cerfa' => $cerfa,
			'year' => (int)mb_substr($from, 0, 4),
			'data' => $data,
			'collectedData' => $collectedData,
			'hasIntracomGoods' => $hasIntracomGoods,
		];

	}

	/**
	 * Douze CA3 mensuelles, une TVA collectée de 100 € chacune, pour vérifier la couverture sans
	 * rien d'autre à calculer.
	 */
	private function months(array $data = ['0207' => 100]): array {

		$declarations = [];

		for($month = 1; $month <= 12; $month++) {

			$from = sprintf('2025-%02d-01', $month);
			$declarations[] = $this->declaration(\vat\Declaration::CA3, $from, date('Y-m-t', strtotime($from)), $data);

		}

		return $declarations;

	}

	private function compute(array $declarations, bool $isSubject = TRUE): array {
		return VatLib::compute($declarations, self::START, self::END, $isSubject);
	}

	private function types(array $result): array {
		return array_column($result['missing'], 'type');
	}

	/** CA3 : la ligne 17 se retire des lignes par taux, les importations et la ligne 15 sortent, A2 reste. */
	public function testCa3(): void {

		$result = $this->compute([
			$this->declaration(\vat\Declaration::CA3, self::START, self::END, [
				'0207' => 2000,
				'0105' => '55.40',
				'0035' => 300,
				'0210' => 100,
				'0600' => 40,
				'0981' => 5000,
			], collectedData: ['0981' => 5000]),
		]);

		$this->assertEquals([], $result['missing']);
		$this->assertEquals(1755.4, $result['declarations'][0]['amount'], '2 000 + 55,40 − 300 (ligne 17), sans les importations ni la ligne 15');
		$this->assertEquals(1755, $result['value']);

	}

	/** Y6 : les sommes à ajouter (5B, AD, 4B) ne disent pas leur part de TVA collectée, elles sortent de GA et la laissent à renseigner. */
	public function testAddedSums(): void {

		foreach([\vat\Declaration::CA3 => '5B', \vat\Declaration::CA12 => 'AD', \vat\Declaration::CA12A => '4B'] as $cerfa => $line) {

			$result = $this->compute([
				$this->declaration($cerfa, self::START, self::END, ['0207' => 2000, '0602' => 12]),
			]);

			$this->assertEquals(NULL, $result['value'], $cerfa.' : GA à renseigner');
			$this->assertEquals([VatLib::ADDED], $this->types($result), $cerfa);
			$this->assertEquals([$line, 12.0], [$result['missing'][0]['line'], $result['missing'][0]['amount']], $cerfa.' : la ligne et sa somme');
			$this->assertEquals(2000.0, $result['declarations'][0]['amount'], $cerfa.' : la somme à ajouter n\'entre pas dans la TVA collectée');

			$zero = $this->compute([
				$this->declaration($cerfa, self::START, self::END, ['0207' => 2000, '0602' => '0.00']),
			]);

			$this->assertEquals(2000, $zero['value'], $cerfa.' : une somme nulle ne laisse rien à renseigner');

		}

	}

	/** CA3 : chacune des quatre bases autoliquidées sans ligne « dont » laisse GA à renseigner, en nommant sa ligne. */
	public function testCa3Unseparable(): void {

		foreach(['0044' => 'A3', '0051' => 'A5', '0030' => 'B3', '0040' => 'B4'] as $field => $line) {

			$result = $this->compute([
				$this->declaration(\vat\Declaration::CA3, self::START, self::END, ['0207' => 2000, $field => 800]),
			]);

			$this->assertEquals(NULL, $result['value'], $line.' non nulle');
			$this->assertEquals([VatLib::BASE], $this->types($result));
			$this->assertEquals($line, $result['missing'][0]['line']);
			$this->assertEquals(800.0, $result['missing'][0]['amount']);
			$this->assertEquals(2000.0, $result['declarations'][0]['amount'], 'le détail garde la TVA collectée de la déclaration');

		}

	}

	/** CA3 : A2 changée après le pré-remplissage peut porter des achats autoliquidés ; une déclaration sans collectedData est tenue pour pré-remplie. */
	public function testCa3OtherTaxable(): void {

		$changed = $this->compute([
			$this->declaration(\vat\Declaration::CA3, self::START, self::END, ['0207' => 2000, '0981' => 6500], collectedData: ['0981' => 5000]),
		]);

		$this->assertEquals(NULL, $changed['value']);
		$this->assertEquals(VatLib::OTHER_TAXABLE_LINE, $changed['missing'][0]['line']);
		$this->assertEquals(6500.0, $changed['missing'][0]['amount']);

		$unchanged = $this->compute([
			$this->declaration(\vat\Declaration::CA3, self::START, self::END, ['0207' => 2000, '0981' => '5000.00'], collectedData: ['0981' => 5000]),
		]);

		$this->assertEquals(2000, $unchanged['value'], 'une chaîne et un nombre de même valeur ne sont pas un changement');

		$old = $this->compute([
			$this->declaration(\vat\Declaration::CA3, self::START, self::END, ['0207' => 2000, '0981' => 6500]),
		]);

		$this->assertEquals(2000, $old['value']);

	}

	/** CA12 : AA, AB et AC sortent avec leur taxe, cessions et livraisons à soi-même restent. */
	public function testCa12(): void {

		$result = $this->compute([
			$this->declaration(\vat\Declaration::CA12, self::START, self::END, [
				'0207' => 3000,
				'0030' => 50,
				'0040' => 70,
				'0044' => 90,
				'0970' => 400,
				'0980' => 30,
				'0600' => 25,
			]),
		]);

		$this->assertEquals([], $result['missing']);
		$this->assertEquals(3430, $result['value'], '3 000 + 400 (cessions) + 30 (livraisons à soi-même), sans AA, AB, AC ni la ligne 18');

	}

	/** CA12 : des acquisitions intracommunautaires de biens rejoignent les lignes par taux sans ligne à elles. */
	public function testCa12IntracomGoods(): void {

		$result = $this->compute([
			$this->declaration(\vat\Declaration::CA12, self::START, self::END, ['0207' => 3000], hasIntracomGoods: TRUE),
		]);

		$this->assertEquals(NULL, $result['value']);
		$this->assertEquals([VatLib::BASE], $this->types($result));
		$this->assertEquals(VatLib::INTRACOM_GOODS, $result['missing'][0]['line']);

	}

	/** CA12A : importations, 9B, 9C, ligne 13 et ligne 14 sortent, les cessions restent. */
	public function testCa12a(): void {

		$result = $this->compute([
			$this->declaration(\vat\Declaration::CA12A, self::START, self::END, [
				'0207' => 1000,
				'0105' => 20,
				'0211' => 60,
				'0030' => 15,
				'0044' => 35,
				'0031' => 45,
				'0600' => 10,
				'0970' => 200,
			]),
		]);

		$this->assertEquals([], $result['missing']);
		$this->assertEquals(1220, $result['value']);

	}

	/** Un mois sans déclaration, au début, au milieu ou à la fin, se nomme par ses dates. */
	public function testUncovered(): void {

		$this->assertEquals(1200, $this->compute($this->months())['value'], 'douze mois couvrent l\'exercice');

		foreach([0 => ['2025-01-01', '2025-01-31'], 5 => ['2025-06-01', '2025-06-30'], 11 => ['2025-12-01', '2025-12-31']] as $index => [$from, $to]) {

			$declarations = $this->months();
			array_splice($declarations, $index, 1);

			$result = $this->compute($declarations);

			$this->assertEquals(NULL, $result['value']);
			$this->assertEquals([['type' => VatLib::UNCOVERED, 'from' => $from, 'to' => $to]], $result['missing']);

		}

	}

	/**
	 * Audit du 14/10/2026, C9 : une CA3 de décembre restée à côté de la CA12 de l'année compterait la TVA de
	 * décembre deux fois. GA passe à renseigner, et le chevauchement nomme les deux déclarations.
	 */
	public function testOverlap(): void {

		$annual = $this->declaration(\vat\Declaration::CA12, self::START, self::END, ['0207' => 1200]);
		$december = $this->declaration(\vat\Declaration::CA3, '2025-12-01', '2025-12-31', ['0207' => 100]);

		$result = $this->compute([$annual, $december]);

		$this->assertEquals(NULL, $result['value'], 'la TVA de décembre n\'est pas additionnée deux fois');
		$this->assertEquals([['type' => VatLib::OVERLAP, 'declaration' => $december, 'previous' => $annual]], $result['missing'], 'le chevauchement nomme les deux déclarations');

		$months = $this->months();
		$months[5]['from'] = '2025-05-15';

		$this->assertEquals([VatLib::OVERLAP], $this->types($this->compute($months)), 'un recouvrement de quinze jours suffit');
		$this->assertEquals([], $this->compute($this->months())['missing'], 'des périodes bout à bout ne se chevauchent pas');

		$text = new ControlUi()->getPdf([['code' => 'uncomputed', 'level' => ControlLib::BLOCKING, 'case' => 'GA', 'key' => NULL, 'associate' => new Associate(), 'amount' => NULL, 'gap' => $result['missing']]], [], FALSE);

		$this->assertTrue(str_contains($text, '31/12/2025') and str_contains($text, '01/12/2025'), 'le bloquant donne les deux périodes');

	}

	/** Une déclaration à cheval sur deux exercices ne dit pas quelle part de sa TVA revient à celui-ci. */
	public function testOverflow(): void {

		$result = $this->compute([
			$this->declaration(\vat\Declaration::CA12, '2024-07-01', '2025-06-30', ['0207' => 1000]),
			$this->declaration(\vat\Declaration::CA12, '2025-07-01', '2026-06-30', ['0207' => 1000]),
		]);

		$this->assertEquals(NULL, $result['value']);
		$this->assertEquals([VatLib::OVERFLOW, VatLib::OVERFLOW], $this->types($result));

	}

	/**
	 * Les quatre régimes : la tenue n'entre pas dans le calcul. Sans déclaration, une structure non
	 * assujettie n'a rien collecté, une structure assujettie laisse GA à renseigner.
	 */
	public function testRegimes(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$empty = $this->compute([], $hasVat);

			$this->assertEquals($hasVat ? NULL : 0, $empty['value'], $label.', sans déclaration');
			$this->assertEquals($hasVat ? [VatLib::UNCOVERED] : [], $this->types($empty), $label);

			$this->assertEquals(1200, $this->compute($this->months(), $hasVat)['value'], $label.', douze déclarations');

		});

	}

}
?>
