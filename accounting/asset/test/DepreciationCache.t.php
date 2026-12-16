<?php
namespace asset;

/**
 * Le cache de DepreciationLib ne doit pas fuir d'une structure à l'autre.
 *
 * La comptabilité est multi-tenant, une base par structure, et les identifiants y sont locaux :
 * l'exercice #2 existe dans des centaines de bases sans désigner la même chose. Mesuré le 2026-08-23
 * sur les 427 bases comptables : 305 structures ont un exercice dont l'identifiant existe aussi chez
 * la structure de référence. Une mémoïsation indexée sur le seul identifiant d'exercice rendrait donc
 * à une structure les dépréciations d'une autre.
 *
 * La clé porte l'identifiant de structure et c'est juste, mais rien ne le vérifiait : assetDepreciation
 * est vide dans tout le parc, donc aucune donnée réelle ne peut mettre le garde en défaut aujourd'hui.
 * Le jour de la première dépréciation enregistrée, il passerait de théorique à seul rempart, sans
 * signal. Ce fichier est ce signal.
 *
 * Lancement : dev/test package=asset file=DepreciationCache
 */
class DepreciationCacheTest extends \account\AccountingTest {

	private const AMOUNT = 1234.56;

	/** La seconde structure comptable, choisie pour partager un identifiant d'exercice avec la #7. */
	private \structure\Structure $eStructureOther;

	/** L'identifiant d'exercice commun aux deux bases : c'est lui qui fait entrer en collision. */
	private int $financialYearId = 0;

	public function init(): void {

		parent::init();

		$financialYearIds = [];

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			$financialYearIds[] = $eFinancialYear['id'];
		}

		$this->eStructureOther = $this->findStructureSharingAFinancialYearId($financialYearIds);

		// Revenir sur la structure de référence : la recherche a promené la connexion, et setUp ouvre
		// sa transaction juste après.
		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

	}

	/**
	 * Une autre structure comptable dont un exercice porte l'un des identifiants donnés.
	 *
	 * Le décor se cherche, l'état testé se pose : ce que ce parcours établit, c'est seulement qu'une
	 * collision existe dans le parc de dev. La dépréciation qui sert au test est créée par le test.
	 */
	private function findStructureSharingAFinancialYearId(array $financialYearIds): \structure\Structure {

		$cStructure = \structure\Feature::model()
			->select(['structure' => ['id', 'version']])
			->whereHasAccounting(TRUE)
			->getCollection()
			->getColumnCollection('structure');

		foreach($cStructure as $eStructureCandidate) {

			if($eStructureCandidate['id'] === $this->eStructure['id']) {
				continue;
			}

			try {
				\structure\StructureLib::connectDatabase($eStructureCandidate, migrate: FALSE);
			} catch(\Exception) {
				continue;
			}

			foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {

				if(in_array($eFinancialYear['id'], $financialYearIds, TRUE)) {

					$this->financialYearId = $eFinancialYear['id'];
					return $eStructureCandidate;

				}

			}

		}

		return new \structure\Structure();

	}

	/** Une fiche minimale, sur la structure courante. */
	private function createAsset(): Asset {

		$e = new Asset([
			'accountNumber' => '215',
			'accountLabel' => '21540000',
			'value' => 5000.0,
			'residualValue' => 0.0,
			'description' => 'TEST cache dépréciation '.uniqid(),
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
			'acquisitionDate' => '2025-01-01',
			'startDate' => '2025-01-01',
			'status' => Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		Asset::model()->insert($e);

		return $e;

	}

	/**
	 * La lecture qui porte le cache, sur l'exercice en collision de la structure courante.
	 *
	 * L'exercice est relu dans la base courante : c'est le même identifiant, jamais le même objet.
	 */
	private function readForAssetId(int $assetId): Depreciation {

		$eFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereId($this->financialYearId)
			->get();

		return DepreciationLib::getByFinancialYearForAsset(new Asset(['id' => $assetId]), $eFinancialYear);

	}

	/**
	 * Le garde lui-même : ce qu'une structure a mis en cache ne doit pas ressortir chez une autre,
	 * pour le même identifiant d'exercice et le même identifiant de fiche.
	 */
	public function testCacheDoesNotLeakAcrossStructures(): void {

		if($this->assertDecorPresent($this->eStructureOther->notEmpty(), 'une autre structure comptable dont un exercice porte le même identifiant qu\'un exercice de la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$eFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection())
			->whereId($this->financialYearId)
			->get();

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'amount' => self::AMOUNT,
			'way' => Depreciation::DOTATION,
			'type' => Depreciation::NORMAL,
			'date' => $eFinancialYear['endDate'],
			'financialYear' => $eFinancialYear,
		]);

		Depreciation::model()->insert($eDepreciation);

		$eRead = $this->readForAssetId($eAsset['id']);

		$this->assertEquals(TRUE, $eRead->notEmpty(), 'la dépréciation se lit dans la structure qui la porte');
		$this->assertEquals(self::AMOUNT, (float)$eRead['amount'], 'et elle porte bien son montant');

		// Le cache est maintenant chargé pour cet identifiant d'exercice. Une autre base, le même
		// identifiant d'exercice, le même identifiant de fiche : rien ne doit remonter.
		\structure\StructureLib::connectDatabase($this->eStructureOther, migrate: FALSE);

		$eLeaked = $this->readForAssetId($eAsset['id']);

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

		$this->assertEquals(
			TRUE,
			$eLeaked->empty(),
			'la structure #'.$this->eStructureOther['id'].' ne voit pas la dépréciation de la #'.$this->eStructure['id'].' sur l\'exercice #'.$this->financialYearId
		);

	}

	/** Le décor sur lequel le test repose, énoncé plutôt que supposé. */
	public function testTheCollisionExists(): void {

		$this->assertEquals(FALSE, $this->eStructureOther->empty(), 'une autre structure comptable partage un identifiant d\'exercice avec la #'.$this->eStructure['id']);
		$this->assertEquals(TRUE, $this->financialYearId > 0, 'et l\'identifiant en collision est connu : #'.$this->financialYearId);

	}

}
?>
