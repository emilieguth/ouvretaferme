<?php
namespace asset;

/**
 * Ce qu'un lien écriture / immobilisation retranche de la valeur brute.
 *
 * amountLeftToAttach() soustrayait la somme de TOUS les liens de la fiche. Or amortize() et
 * dispose() en créent eux-mêmes, via createFromValues(), qui posait le lien avec le mode par défaut
 * de la colonne : une dotation se retrouvait comptée comme une dépense complémentaire. La valeur
 * restante partait donc en négatif dès le premier amortissement, et le sélecteur d'immobilisation
 * du rattachement, qui filtre sur amountLeftToAttach() > 0, n'avait plus aucune candidate.
 *
 * Mesuré avant correction sur les 20 bases de la dev : 306 liens, tous en 'add', et 85 fiches sur
 * les 113 porteuses d'un lien avaient une valeur restante négative. Après requalification, 4.
 *
 * Lancement : dev/test package=asset file=AttachMode
 */
class AttachModeTest extends \account\AccountingTest {

	private const VALUE = 6000.0;

	private function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	/** Une fiche neuve, sans aucun lien : tout son prix reste à justifier. */
	private function createAsset(): Asset {

		$eFinancialYear = $this->eFinancialYear();
		$startDate = $eFinancialYear['startDate'];

		$e = new Asset([
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => self::VALUE,
			'residualValue' => 0.0,
			'description' => 'TEST rattachement '.uniqid(),
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 60 month - 1 day')),
			'status' => Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		Asset::model()->insert($e);

		return $e;

	}

	/**
	 * Une écriture quelconque rattachée à la fiche sous le mode demandé. Le compte n'a pas
	 * d'importance ici : c'est le mode du lien, et lui seul, que la lecture doit regarder.
	 */
	private function attach(Asset $eAsset, float $amount, string $mode, string $accountLabel = '21540000'): void {

		$eFinancialYear = $this->eFinancialYear();

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => mb_substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'TEST rattachement '.$mode,
			'type' => \journal\Operation::DEBIT,
			'amount' => $amount,
		], eAsset: $eAsset, assetMode: $mode);

		if($eOperation->empty()) {
			throw new \Exception('L\'écriture de test n\'a pas été créée');
		}

	}

	/** Relit la fiche avec ses liens, comme le fait le sélecteur du rattachement. */
	private function amountLeftToAttach(Asset $eAsset): float {

		return AssetLib::getById($eAsset['id'])->amountLeftToAttach();

	}

	/** Le témoin : sans aucun lien, tout le prix d'acquisition reste à justifier. */
	public function testUnattachedAssetLeavesFullValue(): void {

		$eAsset = $this->createAsset();

		$this->assertEquals(self::VALUE, $this->amountLeftToAttach($eAsset), 'une fiche sans lien a tout son prix à justifier');

	}

	/** Une justification consomme bien ce qu'elle porte. */
	public function testMatchConsumesTheValue(): void {

		$eAsset = $this->createAsset();

		$this->attach($eAsset, 2000.0, \journal\OperationAsset::MATCH);

		$this->assertEquals(4000.0, $this->amountLeftToAttach($eAsset), 'une justification retranche son montant');

	}

	/** Une dépense complémentaire aussi : c'est elle qui a fait la valeur brute. */
	public function testAddConsumesTheValue(): void {

		$eAsset = $this->createAsset();

		$this->attach($eAsset, 1500.0, \journal\OperationAsset::ADD);

		$this->assertEquals(4500.0, $this->amountLeftToAttach($eAsset), 'une dépense complémentaire retranche son montant');

	}

	/** Le défaut d'origine : une dotation ne justifie rien du prix d'acquisition. */
	public function testAmortizationDoesNotConsumeTheValue(): void {

		$eAsset = $this->createAsset();

		$this->attach($eAsset, 1200.0, \journal\OperationAsset::AMORTIZATION, '68112215');

		$this->assertEquals(self::VALUE, $this->amountLeftToAttach($eAsset), 'une dotation ne retranche rien');

	}

	/** Ni une écriture de sortie. */
	public function testDisposalDoesNotConsumeTheValue(): void {

		$eAsset = $this->createAsset();

		$this->attach($eAsset, self::VALUE, \journal\OperationAsset::DISPOSAL, '65700000');

		$this->assertEquals(self::VALUE, $this->amountLeftToAttach($eAsset), 'une écriture de sortie ne retranche rien');

	}

	/**
	 * Le cas mesuré en production, reconstitué : la fiche est justifiée en entier, puis un exercice
	 * la dote. Sans la distinction de mode, la valeur restante tombe à -1 200 et la fiche disparaît
	 * du sélecteur de rattachement.
	 */
	public function testAmortizedAssetDoesNotGoNegative(): void {

		$eAsset = $this->createAsset();

		$this->attach($eAsset, self::VALUE, \journal\OperationAsset::MATCH);
		$this->attach($eAsset, 1200.0, \journal\OperationAsset::AMORTIZATION, '68112215');
		$this->attach($eAsset, 1200.0, \journal\OperationAsset::AMORTIZATION, '28151000');

		$this->assertEquals(0.0, $this->amountLeftToAttach($eAsset), 'une fiche entièrement justifiée puis amortie reste à zéro, pas en négatif');

	}

	/**
	 * Un élément non vide sans mode est une erreur de programmation, pas une donnée : le mode par
	 * défaut de la colonne est précisément ce qui a produit le défaut d'origine.
	 */
	public function testAssetWithoutModeIsRefused(): void {

		$eAsset = $this->createAsset();
		$eFinancialYear = $this->eFinancialYear();

		$refused = FALSE;

		try {

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'date' => $eFinancialYear['startDate'],
				'accountNumber' => '215',
				'accountLabel' => '21540000',
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
				'description' => 'TEST sans mode',
				'type' => \journal\Operation::DEBIT,
				'amount' => 100.0,
			], eAsset: $eAsset);

		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertEquals(TRUE, $refused, 'une immobilisation sans mode de rattachement est refusée');

	}

	/** Une ligne du plan d'amortissement : c'est elle, et non le lien d'écriture, que acceptAttach() lit. */
	private function amortize(Asset $eAsset, float $amount): void {

		$eFinancialYear = $this->eFinancialYear();

		$eAmortization = new Amortization([
			'asset' => $eAsset,
			'amount' => $amount,
			'type' => Amortization::ECONOMIC,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);

		Amortization::model()->insert($eAmortization);

	}

	/**
	 * Le formulaire de rattachement, reconstitué : une écriture seule, puis le build() du panneau.
	 * C'est lui, et non createFromValues(), qui porte les contrôles de recevabilité du lien.
	 *
	 * @return array{0: bool, 1: \FailWatch} le lien est-il accepté, et le watcher pour le lire
	 */
	private function buildAttachment(Asset $eAsset, string $accountLabel, float $amountOperation, float $amountAttached, string $mode): array {

		$eFinancialYear = $this->eFinancialYear();

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => mb_substr($accountLabel, 0, 3),
			'accountLabel' => $accountLabel,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'TEST panneau '.$mode,
			'type' => \journal\Operation::CREDIT,
			'amount' => $amountOperation,
		]);

		$fw = new \FailWatch();

		new \journal\OperationAsset()->build(['mode', 'asset', 'operation', 'amount'], [
			'mode' => $mode,
			'asset' => $eAsset['id'],
			'operation' => $eOperation['id'],
			'amount' => $amountAttached,
		]);

		return [$fw->ok(), $fw];

	}

	/**
	 * Le cas remonté à la relecture : une écriture 757 rattachée à un bien déjà amorti et entièrement
	 * justifié échouait en OperationAsset::asset.canAttach. Les trois contrôles du lien décrivent la
	 * construction de la valeur brute — acceptAttach(), reste à justifier, plafond de la fiche — et
	 * s'appliquaient à un mode qui n'y touche pas.
	 */
	public function testDisposalAttachesToAnAmortizedAsset(): void {

		$eAsset = $this->createAsset();

		$this->attach($eAsset, self::VALUE, \journal\OperationAsset::MATCH);
		$this->amortize($eAsset, 1200.0);

		[$ok, $fw] = $this->buildAttachment(AssetLib::getById($eAsset['id']), '75700000', 4800.0, 4000.0, \journal\OperationAsset::DISPOSAL);

		$this->assertEquals(TRUE, $ok, 'un produit de cession se rattache à un bien amorti et justifié : '.$fw);

	}

	/** La contrepartie : le mode qui porte la valeur brute reste, lui, refusé sur un bien amorti. */
	public function testAddIsStillRefusedOnAnAmortizedAsset(): void {

		$eAsset = $this->createAsset();

		$this->amortize($eAsset, 1200.0);

		[$ok, $fw] = $this->buildAttachment(AssetLib::getById($eAsset['id']), '21540000', 500.0, 500.0, \journal\OperationAsset::ADD);

		$this->assertEquals(FALSE, $ok, 'une dépense complémentaire sur un bien amorti reste refusée');
		$this->assertEquals(TRUE, $fw->has('OperationAsset::asset.canAttach'), 'le refus est bien celui de la valeur brute : '.$fw);

	}

	/** Et une justification reste plafonnée par ce qui reste à justifier. */
	public function testMatchIsStillCappedByTheRemainingValue(): void {

		$eAsset = $this->createAsset();

		$this->attach($eAsset, self::VALUE, \journal\OperationAsset::MATCH);

		[$ok, $fw] = $this->buildAttachment(AssetLib::getById($eAsset['id']), '21540000', 500.0, 500.0, \journal\OperationAsset::MATCH);

		$this->assertEquals(FALSE, $ok, 'une justification sur une fiche déjà entièrement justifiée reste refusée');
		$this->assertEquals(TRUE, $fw->has('OperationAsset::asset.noAmountLeft'), 'le refus est bien celui du reste à justifier : '.$fw);

	}

	/**
	 * Chaque mode de l'enum est nommé par les trois contrôles du lien.
	 *
	 * Ils sont écrits en match sans default : c'est ce qui fait qu'un mode ajouté à l'enum sans passer
	 * par eux échoue au lieu d'hériter en silence de l'absence de contrôle. Encore faut-il que cet
	 * échec se voie avant la production, et non au premier rattachement d'un utilisateur.
	 */
	public function testEveryModeIsHandledByTheChecks(): void {

		$eAsset = $this->createAsset();
		$modes = \journal\OperationAsset::model()->getPropertyEnum('mode');

		$this->assertEquals(TRUE, count($modes) >= 4, 'l\'enum des modes est bien lu : '.implode(', ', $modes));

		foreach($modes as $mode) {

			$unhandled = NULL;

			try {
				$this->buildAttachment(AssetLib::getById($eAsset['id']), '21540000', 1000.0, 500.0, $mode);
			} catch(\UnhandledMatchError $e) {
				$unhandled = $e->getMessage();
			}

			$this->assertEquals(NULL, $unhandled, 'le mode '.$mode.' est traité par les contrôles du lien');

		}

	}

}
?>
