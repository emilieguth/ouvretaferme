<?php
namespace journal;

/**
 * Ce qu'un report de charge ou de produit constaté d'avance fait à l'écriture d'origine qui le porte.
 *
 * Depuis le lot 7 de l'étude de l'engagement, un report est la mémoire de ce que la clôture a passé :
 * une ligne au statut RECORDED, posée sur la ligne de charge ou de produit du groupe de clôture pour
 * une pièce, sur l'écriture d'origine choisie pour une ligne saisie à la main. Ce second cas est le
 * seul où un report désigne une écriture que l'utilisateur peut toucher, et la règle est celle des
 * rattachements d'immobilisation : l'écriture se modifie en place, elle ne se détruit pas. Un report
 * posé sur une écriture de clôture part avec son groupe, par la clôture seule.
 *
 * Deux défauts d'avant sont gardés en témoin :
 *
 * 1. Le report survivait à son écriture. journal\Deferral désigne l'écriture qu'il étale, aucune
 *    contrainte de clé étrangère ne le retient, et deleteByHash() ne le regardait pas. Un report
 *    pointant sur un identifiant disparu s'affichait encore, sans libellé, sans montant ni date.
 *    Il ne survit plus, et il ne part plus non plus : l'écriture qui le porte ne se détruit pas.
 *
 * 2. La modification se journalisait sous l'événement de création, ce qui rendait le filtre par
 *    événement de l'écran d'audit aveugle aux modifications.
 *
 * Lancement : dev/test package=journal file=DeferralCascade
 */
class DeferralCascadeTest extends \account\AccountingTest {

	/**
	 * Le cas nominal : le groupe d'une écriture d'origine qui porte un report ne se supprime pas.
	 *
	 * Le report désigne des écritures de clôture en 486 ou 487 qui, elles, restent : supprimer
	 * l'origine les laisserait sans justification. C'est acceptDelete() du report qui refuse, et
	 * deleteGroup() le consulte avant de toucher aux écritures.
	 */
	public function testDeletingAGroupWithADeferralIsRefused(): void {

		$eOperation = $this->createChargeOperation();
		$eDeferral = $this->createDeferral($eOperation);

		$this->assertEquals(Deferral::RECORDED, $eDeferral['status'], 'la mémoire d\'un report passé est au statut RECORDED');
		$this->assertEquals(1, $this->countDeferrals($eOperation), 'le report est bien posé sur l\'écriture');

		$refused = FALSE;

		try {
			OperationLib::deleteByHash($eOperation['hash']);
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertEquals(TRUE, $refused, 'la suppression du groupe est refusée');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'l\'écriture est intacte');
		$this->assertEquals(TRUE, DeferralLib::getById($eDeferral['id'])->exists(), 'le report aussi');

	}

	/**
	 * Corriger un libellé ne coûte plus le report.
	 *
	 * Ce test disait l'inverse quand la cascade a été écrite, et c'était le prix assumé de la
	 * correction : une modification détruisait le groupe, le report partait avec lui. Le geste le plus
	 * courant, corriger un libellé, effaçait donc silencieusement un report que l'utilisateur n'avait
	 * pas touché.
	 *
	 * L'update en place lève ce prix : la correction ne touchant à rien de ce qui décide de la forme
	 * du groupe, aucune écriture n'est détruite et le report n'a aucune raison de partir. Les autres
	 * chemins sont refusés, testRebuildingAGroupWithADeferralIsRefused() le vérifie juste en dessous.
	 */
	public function testUpdatingALabelKeepsItsDeferral(): void {

		$eOperation = $this->createChargeOperation();
		$eDeferral = $this->createDeferral($eOperation);

		$cOperation = $this->updateDescription($eOperation, 'TEST report libellé corrigé');

		$this->assertEquals(1, $cOperation->count(), 'le groupe garde sa seule écriture');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'sous le même identifiant');
		$this->assertEquals('TEST report libellé corrigé', OperationLib::getById($eOperation['id'])['description'], 'le libellé est corrigé');
		$this->assertEquals(TRUE, DeferralLib::getById($eDeferral['id'])->exists(), 'et le report est toujours là');

	}

	/**
	 * Une modification qui reconstruit le groupe est refusée comme une suppression : elle détruit
	 * puis recrée, et le report désignerait une écriture disparue.
	 *
	 * Le levier est un POST sans aucun identifiant d'écriture, et il découle du partage lui-même : une
	 * écriture dont l'identifiant n'est pas posté est jetable, donc un groupe dont rien n'est posté se
	 * reconstruit entier. C'est le cas d'un appelant qui ne passe pas par le formulaire.
	 */
	public function testRebuildingAGroupWithADeferralIsRefused(): void {

		$eOperation = $this->createChargeOperation();
		$eDeferral = $this->createDeferral($eOperation);

		$refused = FALSE;

		try {
			$this->updateDescription($eOperation, 'TEST report sans désignation', nameLines: FALSE);
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertEquals(TRUE, $refused, 'la reconstruction est refusée');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'l\'écriture est intacte, sous le même identifiant');
		$this->assertEquals(TRUE, DeferralLib::getById($eDeferral['id'])->exists(), 'le report aussi');

	}

	/**
	 * Le retrait d'une ligne portant un report est refusé, il ne l'emporte pas.
	 *
	 * Première réponse écrite ici : le retrait emportait le report, par symétrie avec la suppression du
	 * groupe. Le cas mesuré ensuite sur une cession d'immobilisation a montré ce que ça vaut — retirer
	 * une ligne rattachée laisse au journal une écriture orpheline de celles qui lui donnaient son sens.
	 * Le report suit la même règle : la ligne se modifie, elle ne se retire pas.
	 */
	public function testRemovingALineWithADeferralIsRefused(): void {

		$eOperation = $this->createChargeOperation();
		$eOperationRemoved = $this->createChargeOperation();

		Operation::model()->update($eOperationRemoved, ['hash' => $eOperation['hash']]);

		$eDeferral = $this->createDeferral(OperationLib::getById($eOperationRemoved['id']));

		$fw = new \FailWatch();

		// Le formulaire ne poste que la première ligne : la seconde est retirée.
		$this->updateDescription($eOperation, 'TEST retrait avec report');

		$this->assertEquals(TRUE, $fw->ko(), 'le retrait est refusé');
		$this->assertEquals(TRUE, OperationLib::getById($eOperationRemoved['id'])->exists(), 'la ligne est intacte');
		$this->assertEquals(TRUE, DeferralLib::getById($eDeferral['id'])->exists(), 'son report aussi');

	}

	/** Le second défaut : l'événement journalisé doit dire ce qui a été fait. */
	public function testWritingAGroupLogsTheRightEvent(): void {

		$eOperation = $this->createChargeOperation();

		$this->updateDescription($eOperation, 'TEST événement de journal');

		$eLog = \securing\Log::model()
			->select(['event', 'data'])
			->whereEvent('IN', [\securing\LogSetting::EVENT_OPERATION_CREATE, \securing\LogSetting::EVENT_OPERATION_UPDATE])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(\securing\LogSetting::EVENT_OPERATION_UPDATE, $eLog['event'], 'une modification se journalise sous son propre événement');
		$this->assertEquals(1, $eLog['data']['nOperation'], 'et garde le nombre d\'écritures écrites');

	}

	/**
	 * Le témoin du test précédent : sans lui, un appel qui ne journaliserait plus rien du tout ferait
	 * remonter le log d'une exécution antérieure et passerait pour un succès.
	 */
	public function testCreatingAGroupStillLogsACreation(): void {

		$this->createChargeOperationFromForm();

		$eLog = \securing\Log::model()
			->select(['event'])
			->whereEvent('IN', [\securing\LogSetting::EVENT_OPERATION_CREATE, \securing\LogSetting::EVENT_OPERATION_UPDATE])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(\securing\LogSetting::EVENT_OPERATION_CREATE, $eLog['event'], 'une création reste une création');

	}

	private function eFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/**
	 * Un compte de charge du plan de la structure, et non un numéro écrit en dur : un report de charge
	 * ne se pose que sur une écriture de la classe 6, et askByClass() refuse un compte absent du plan.
	 * Aucun des deux ne se devine sans lire le plan.
	 */
	private function chargeAccount(): \account\Account {

		$eAccount = \account\Account::model()
			->select(['id', 'class', 'journalCode'])
			->where('class LIKE "'.\account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%"')
			->sort(['class' => SORT_ASC])
			->get();

		if($eAccount->empty()) {
			throw new \Exception('Aucun compte de charge au plan de la structure de référence #'.static::STRUCTURE);
		}

		return $eAccount;

	}

	/**
	 * Une charge datée du premier jour de l'exercice : le report se calcule au prorata des jours
	 * restants, une écriture datée de la fin ne laisserait presque rien à étaler.
	 */
	private function createChargeOperation(): Operation {

		$eFinancialYear = $this->eFinancialYear();
		$eAccount = $this->chargeAccount();

		$eOperation = OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eAccount['journalCode']['id'] ?? JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $eAccount['class'],
			'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'TEST report constaté d\'avance',
			'document' => 'TEST report constaté d\'avance',
			'amount' => 1200.00,
			'type' => Operation::DEBIT,
			'vatRate' => 0,
		]);

		return OperationLib::getById($eOperation['id']);

	}

	/** La même écriture, mais par le chemin du formulaire de saisie, qui seul journalise. */
	private function createChargeOperationFromForm(): \Collection {

		$eFinancialYear = $this->eFinancialYear();
		$eAccount = $this->chargeAccount();

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		return OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => $eAccount['class']],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($eAccount['class'])],
			'description' => [0 => 'TEST création journalisée'],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 1200.00],
		]);

	}

	/**
	 * Le report tel que le point de clôture le pose sur une ligne saisie à la main : la période de la
	 * pièce, qui finit après l'exercice, et la part reportée, la moitié de la charge ici. Il passe par
	 * build(), comme dans le produit.
	 */
	private function createDeferral(Operation $eOperation): Deferral {

		$fw = new \FailWatch();

		$eDeferral = new Deferral([
			'type' => Deferral::CHARGE,
			'financialYear' => $eOperation['financialYear'],
			'status' => Deferral::RECORDED,
		]);

		$eDeferral->build(['operation', 'startDate', 'endDate', 'amount'], [
			'operation' => $eOperation['id'],
			'startDate' => $eOperation['date'],
			'endDate' => date('Y-m-d', strtotime($eOperation['financialYear']['endDate'].' + 6 months')),
			'amount' => 600.00,
		]);

		$fw->validate();

		DeferralLib::create($eDeferral);

		return Deferral::model()
			->select(Deferral::getSelection())
			->whereOperation($eOperation)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private function countDeferrals(Operation $eOperation): int {

		return Deferral::model()
			->whereOperation($eOperation)
			->count();

	}

	/**
	 * Modifie le groupe comme le fait le formulaire : il détruit et recrée, le rang de la ligne étant
	 * le seul repère commun entre l'ancienne écriture et sa remplaçante.
	 */
	private function updateDescription(Operation $eOperation, string $description, bool $nameLines = TRUE): \Collection {

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$input = [
			'financialYear' => $eOperation['financialYear']['id'],
			'hash' => $eOperation['hash'],
			'id' => [0 => $eOperation['id']],
			'date' => [0 => $eOperation['date']],
			'accountNumber' => [0 => $eOperation['accountNumber']],
			'accountLabel' => [0 => $eOperation['accountLabel']],
			'description' => [0 => $description],
			'type' => [0 => $eOperation['type']],
			'amount' => [0 => (float)$eOperation['amount']],
		];

		// Un POST sans aucun identifiant : rien n'est apparié, donc rien n'est réécrit.
		if($nameLines === FALSE) {
			$input['id'] = [];
		}

		return OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

	}

}
?>
