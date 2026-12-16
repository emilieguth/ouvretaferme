<?php
namespace asset;

/**
 * La cession partielle d'une immobilisation.
 *
 * Le modèle suit Isacompta : la fiche d'origine est cédée sur la quote-part vendue, une fiche neuve
 * reprend la part conservée. Ce qui se vérifie ici, c'est que rien ne se perd et que rien ne se
 * compte deux fois — la somme des deux fiches doit rendre le bien d'origine, à l'euro près.
 *
 * Lancement : dev/test package=asset file=PartialDisposal
 */
class PartialDisposalTest extends AssetFixtureTest {

	const VALEUR = 10000.0;

	private function eAssetCreated(float $economicAmortization = 2000.0): Asset {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$e = new Asset([
			'accountNumber' => '215', 'accountLabel' => '21540000',
			'description' => 'TEST cession partielle',
			'value' => self::VALEUR, 'residualValue' => 0.0,
			'acquisitionDate' => '2022-01-01', 'startDate' => '2022-01-01', 'acquisitionVat' => TRUE,
			'economicMode' => Asset::LINEAR, 'economicDuration' => 120,
			'fiscalMode' => Asset::LINEAR, 'fiscalDuration' => 120,
			'isExcess' => FALSE, 'isGrant' => FALSE,
			'excessAmortization' => 0.0, 'excessRecovery' => 0.0,
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => $economicAmortization,
			'status' => Asset::ONGOING,
			'createdBy' => $this->getUser(),
		]);

		Asset::model()->insert($e);

		return AssetLib::getById($e['id']);

	}

	/**
	 * 10 000 € dont 2 000 € déjà amortis. On cède 3 000 €, soit 30 %.
	 *
	 * La fiche d'origine garde en base sa valeur d'acquisition et son historique : c'est ce qu'elle
	 * valait sur les exercices antérieurs à la cession. Ce qui sort vit dans disposedValue, et c'est
	 * la lecture par exercice qui ramène la fiche à 3 000 € et son cumul à 30 %. La fiche conservée
	 * naît à 7 000 € avec 1 400 € de cumul repris, et les deux moitiés rendent l'entier au registre.
	 */
	public function testSplitSharesValueAndAmortization(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated();

		AssetLib::disposePartially($eAsset, 3000.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2500.0,
		], simulate: FALSE);

		$eAssetDisposed = AssetLib::getById($eAsset['id']);
		$eAssetKept = Asset::model()
			->select(Asset::getSelection())
			->whereSplitFrom($eAsset['id'])
			->get();

		$this->assertEquals(self::VALEUR, (float)$eAssetDisposed['value'], "la valeur d'acquisition ne bouge pas : elle vaut pour les exercices antérieurs");
		$this->assertEquals(3000.0, (float)$eAssetDisposed['disposedValue'], 'ce qui sort du bilan est enregistré à part');
		$this->assertEquals(TRUE, $eAssetKept->notEmpty(), 'une fiche est créée pour la part conservée');
		$this->assertEquals(7000.0, (float)$eAssetKept['value'], 'qui porte le reste du brut');
		// Le cumul repris porte 70 % du cumul du bien entier À LA DATE DE CESSION, dotation de
		// l'exercice comprise : 2 000 € d'ouverture plus 1 000 € d'annuité, soit 3 000 € × 70 %.
		$this->assertEquals(2100.0, (float)$eAssetKept['economicAmortization'], 'et 70 % du cumul à la date de cession');

		// Le lien inverse, que seule la sélection sait charger : la fiche cédée ne porte aucun champ
		// vers la part conservée, c'est la délégation sur splitFrom qui le remonte.
		$this->assertEquals($eAssetKept['id'], $eAssetDisposed['eAssetKept']['id'], 'la fiche cédée remonte la part conservée');
		$this->assertEquals(TRUE, $eAssetKept['eAssetKept']->empty(), 'et la part conservée ne remonte rien');
		$this->assertEquals($eAsset['id'], $eAssetKept['splitFrom']['id'], 'le lien direct reste dans l\'autre sens');

		// Au registre de l'exercice de cession, la fiche d'origine ne pèse plus que ce qui est sorti :
		// c'est la lecture qui projette, la base gardant l'historique.
		$cAssetRegister = AssetLib::getAssetsByFinancialYear($eFinancialYear);
		$eAssetDisposedRegister = $cAssetRegister->findById($eAssetDisposed['id']);
		$eAssetKeptRegister = $cAssetRegister->findById($eAssetKept['id']);

		$this->assertEquals(3000.0, (float)$eAssetDisposedRegister['value'], 'le registre de l\'exercice ne compte que la quote-part vendue');

		$this->assertEquals(
			self::VALEUR,
			round((float)$eAssetDisposedRegister['value'] + (float)$eAssetKeptRegister['value'], 2),
			'les deux fiches rendent la valeur d\'origine'
		);

		$this->assertEquals($eFinancialYear['endDate'], $eAssetKept['resumeDate'], 'la scission prend effet à la date de cession');

		// Le cumul enregistré reste celui du bien entier, et c'est le registre qui en retient 30 %.
		// Sans cette projection la fiche porterait le cumul entier contre une valeur réduite, donc
		// une valeur nette négative au registre comme au bilan.
		$this->assertEquals(3000.0, round($eAssetDisposed->sumAmortizations(), 2), 'la fiche garde le cumul du bien entier');
		$this->assertEquals(900.0, round($eAssetDisposedRegister->sumAmortizations(), 2), 'le registre de la fiche cédée suit sa quote-part');

		$this->assertEquals(
			round((float)$eAssetDisposedRegister['value'] - 900.0 + (float)$eAssetKeptRegister['value'] - (float)$eAssetKeptRegister['economicAmortization'], 2),
			round(self::VALEUR - 3000.0, 2),
			'et les deux valeurs nettes rendent celle du bien entier'
		);
		$this->assertEquals(Asset::SOLD, $eAssetDisposed['status'], 'la fiche d\'origine est sortie');
		$this->assertEquals(Asset::ONGOING, $eAssetKept['status'], 'la part conservée continue');

	}

	/**
	 * Les écritures de sortie ne portent que sur la quote-part : le bilan ne doit perdre que ce qui
	 * est vendu. Le brut crédité est celui de la part cédée, et le cumul débité sa quote-part.
	 */
	public function testEntriesOnlyCarryTheDisposedShare(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated();

		$cOperation = AssetLib::disposePartially($eAsset, 3000.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 2500.0,
		], simulate: TRUE);

		$eCredit = $cOperation->find(
			fn($e) => mb_substr($e['accountLabel'], 0, 3) === '215' and $e['type'] === \journal\Operation::CREDIT,
			limit: 1,
			default: new \journal\Operation()
		);

		$this->assertEquals(3000.0, round((float)$eCredit['amount'], 2), 'seul le brut cédé sort du bilan');

		// Le cumul débité porte 30 % du cumul du bien entier à la date de sortie, dotation de
		// l'exercice comprise : (2 000 + 1 000) × 30 %. En simulation cette dotation n'est pas encore
		// écrite en base — l'oublier ne débiterait que 30 % des 2 000 € d'ouverture.
		$eDebit28 = $cOperation->find(
			fn($e) => mb_substr($e['accountLabel'], 0, 2) === '28' and $e['type'] === \journal\Operation::DEBIT,
			limit: 1,
			default: new \journal\Operation()
		);

		$this->assertEquals(900.0, round((float)$eDebit28['amount'], 2), 'le cumul débité comprend la dotation de l\'exercice');

		$this->assertEquals(
			round($this->sumType($cOperation, \journal\Operation::DEBIT), 2),
			round($this->sumType($cOperation, \journal\Operation::CREDIT), 2),
			'les écritures s\'équilibrent'
		);

	}

	/**
	 * L'aperçu tombe au centime sur ce que la validation écrit.
	 *
	 * La validation écrit la dotation de l'exercice, puis proratise le cumul qui la comprend, en une
	 * fois. L'aperçu proratisait le cumul d'ouverture et la dotation chacun de son côté, et les deux
	 * arrondis pouvaient s'écarter d'un centime de l'unique arrondi de la validation, sur la reprise
	 * des amortissements comme sur la valeur nette, donc sur le résultat annoncé. Les montants sont
	 * choisis pour que les deux arrondis séparés tombent au centime inférieur et que leur somme exacte
	 * passe au supérieur : 2 000,03 € et 1 000 € de dotation, cédés pour 12,3404 % du bien.
	 */
	public function testPreviewMatchesWrittenEntriesToTheCent(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated(2000.03);

		$input = [
			'disposalReason' => Asset::SALE,
			'endedDate' => $eFinancialYear['endDate'],
			'amountSold' => 1000.0,
		];

		$cOperationPreview = AssetLib::disposePartially($eAsset, 1234.04, $input, simulate: TRUE);

		AssetLib::disposePartially(AssetLib::getById($eAsset['id']), 1234.04, $input, simulate: FALSE);

		$cOperationWritten = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection()
			->getColumnCollection('operation');

		$this->assertEquals(
			$this->describeEntries($cOperationWritten),
			$this->describeEntries($cOperationPreview),
			'l\'aperçu annonce les lignes que la validation écrit'
		);

	}

	/**
	 * Le contrôle qui compte : une scission EN COURS d'exercice ne doit ni recouvrir ni laisser de
	 * trou.
	 *
	 * Sur un bien de 10 000 € amorti sur dix ans, scindé à 30 % au bout de six mois, la charge de
	 * l'exercice n'est PAS l'annuité pleine de 1 000 € : le bien n'a été entier que la moitié de
	 * l'année. Elle vaut 500 € pour cette moitié, plus 350 € pour la part conservée sur le second
	 * semestre — 850 €, et le reste appartient à un bien qui n'est plus là.
	 *
	 * C'est la proratisation de la première période depuis la date de reprise qui rend ce 350 €
	 * possible : sans elle, la part conservée recevait une annuité pleine et recouvrait un semestre
	 * déjà couvert par le bien entier.
	 */
	public function testSplitMidYearNeitherOverlapsNorGaps(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		// L'annuité du bien entier sur l'exercice, avant toute scission.
		$eAssetWhole = $this->eAssetCreated();
		$annuiteEntiere = 0.0;
		foreach(AmortizationLib::computeTable($eAssetWhole) as $period) {
			if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {
				$annuiteEntiere = (float)$period['amortizationValue'];
			}
		}

		$this->assertTrue($annuiteEntiere > 0, 'le bien entier porte bien une annuité sur cet exercice');

		// La même fiche, scindée au milieu de l'exercice.
		$eAsset = $this->eAssetCreated();
		$milieu = date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 6 month'));

		$cOperation = AssetLib::disposePartially($eAsset, 3000.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $milieu,
			'amountSold' => 2500.0,
		], simulate: FALSE);

		// Ce que la part cédée a doté jusqu'à sa sortie.
		$dotationCedee = $cOperation->find(
			fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::ASSETS_AMORTIZATION_CHARGE_CLASS) and $e['type'] === \journal\Operation::DEBIT,
			limit: 1,
			default: new \journal\Operation()
		);

		// Ce que la part conservée dotera sur le reste de l'exercice.
		$eAssetKept = AssetLib::getById(
			Asset::model()->select(['id'])->whereSplitFrom($eAsset['id'])->get()['id']
		);

		$dotationConservee = 0.0;
		foreach(AmortizationLib::computeTable($eAssetKept) as $period) {
			if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {
				$dotationConservee = (float)$period['amortizationValue'];
			}
		}

		$this->assertTrue($dotationConservee > 0, 'la part conservée dote la fin de l\'exercice');

		// La part cédée dote le bien ENTIER jusqu'à sa sortie : un semestre sur 10 000 €.
		$this->assertTrue(
			abs((float)$dotationCedee['amount'] - $annuiteEntiere / 2) <= 1.0,
			'la dotation jusqu\'à la cession couvre le bien entier sur le semestre ('.$dotationCedee['amount'].')'
		);

		// La part conservée dote le second semestre sur sa seule base : 70 % de la moitié.
		$this->assertTrue(
			abs($dotationConservee - $annuiteEntiere * 0.7 / 2) <= 1.0,
			'la part conservée dote le second semestre sur sa base ('.$dotationConservee.')'
		);

		// Ni trou ni recouvrement : les deux périodes se succèdent exactement.
		$total = round((float)$dotationCedee['amount'] + $dotationConservee, 2);

		$this->assertTrue(
			abs($total - $annuiteEntiere * (1 + 0.7) / 2) <= 1.0,
			'les deux morceaux se succèdent sans trou ni recouvrement ('.$total.')'
		);

	}

	/**
	 * Le registre de la part conservée : son cumul repris couvre une période qui commence DANS
	 * l'exercice affiché, la fraction correspondante appartient donc à sa dotation d'exercice et non
	 * à son cumul antérieur. Sans ce partage, la colonne « dotation de l'exercice » du registre
	 * annonce moins que la charge portée par le 6811.
	 */
	public function testRegisterSplitsResumedCumulOnItsFinancialYear(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$eAsset = $this->eAssetCreated();

		// Scission le 19 d'un mois : c'est le cas qui fait travailler le prorata aux deux bouts.
		$milieu = date('Y-m', strtotime($eFinancialYear['startDate'].' + 6 month')).'-19';

		AssetLib::disposePartially($eAsset, 3000.0, [
			'disposalReason' => Asset::SALE,
			'endedDate' => $milieu,
			'amountSold' => 2500.0,
		], simulate: FALSE);

		$eAssetKeptId = Asset::model()->select(['id'])->whereSplitFrom($eAsset['id'])->get()['id'];

		$register = AmortizationLib::getByFinancialYear($eFinancialYear, 'asset');

		$line = NULL;
		foreach($register as $amortization) {
			if($amortization['id'] === $eAssetKeptId) {
				$line = $amortization;
				break;
			}
		}

		$this->assertTrue($line !== NULL, 'la part conservée figure au registre de l\'exercice');

		$eAssetKept = AssetLib::getById($eAssetKeptId);

		// Le partage ne crée ni ne détruit rien : cumul antérieur + dotation vaut toujours cumul fin.
		$this->assertEquals(
			round($line['economic']['startFinancialYearValue'] + $line['economic']['currentFinancialYearAmortization'], 2),
			round($line['economic']['endFinancialYearValue'], 2),
			'le partage laisse le cumul de fin inchangé'
		);

		// Reclassé plus plan : sur l'exercice de la scission, la part conservée supporte exactement
		// l'annuité qu'elle aurait supportée sans scission — 7 000 € sur 120 mois, soit 700 €. Les
		// 198 jours d'avant la scission viennent du cumul repris, les 162 d'après du plan. Compter
		// l'après en mois entiers n'en rendrait que cinq, soit 291,67 € et un total de 676,67 €.
		$this->assertEquals(
			700.0,
			round((float)$line['economic']['currentFinancialYearAmortization'], 2),
			'l\'exercice de la scission porte l\'annuité entière de la part conservée'
		);

		// Une part du cumul repris est passée en dotation de l'exercice.
		$this->assertTrue(
			$line['economic']['startFinancialYearValue'] < (float)$eAssetKept['economicAmortization'],
			'le cumul antérieur est inférieur au cumul repris ('.$line['economic']['startFinancialYearValue'].')'
		);

		// Cette part est l'annuité de la part conservée jusqu'à la scission : 7 000 € sur 120 mois,
		// soit 700 € l'an, sur six mois pleins et dix-huit jours — 198 jours commerciaux.
		$this->assertTrue(
			abs((float)$eAssetKept['economicAmortization'] - $line['economic']['startFinancialYearValue'] - round(700 * 198 / 360, 2)) <= 1.0,
			'et vaut l\'annuité de la part conservée jusqu\'à la scission ('.round((float)$eAssetKept['economicAmortization'] - $line['economic']['startFinancialYearValue'], 2).')'
		);

	}

	private function sumType(\Collection $cOperation, string $type): float {

		return $cOperation->find(fn($e) => $e['type'] === $type)->sum('amount');

	}

	/**
	 * Les bornes : céder zéro ou la totalité n'est pas une cession partielle.
	 */
	public function testBoundsAreRefused(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated();

		$input = ['disposalReason' => Asset::SALE, 'endedDate' => $eFinancialYear['endDate'], 'amountSold' => 100.0];

		foreach([0.0, -50.0, self::VALEUR, self::VALEUR + 1] as $valeur) {

			try {
				AssetLib::disposePartially($eAsset, $valeur, $input, simulate: TRUE);
				$this->assertTrue(FALSE, 'la valeur '.$valeur.' aurait dû être refusée');
			} catch(\NotExpectedAction $e) {
				$this->assertPass();
			}

		}

	}

}
?>
