<?php
namespace financialYear;

/**
 * L'affectation du résultat de l'exercice précédent.
 *
 * Le résultat de N arrive dans l'exercice N+1 par le bilan d'ouverture, au compte 120 s'il est
 * bénéficiaire, 129 s'il est déficitaire. Il y reste jusqu'à ce que l'assemblée générale décide de
 * sa destination — la doctrine est unanime, l'écriture d'affectation se date du procès-verbal, et
 * l'assemblée doit se tenir dans les six mois de la clôture. Ni Pennylane ni Indy n'affectent
 * d'office à l'ouverture ; Pennylane ne génère même que l'à-nouveau.
 *
 * Le compte 108, en entreprise individuelle, fait exception et n'est pas traité ici : il n'y a pas
 * d'assemblée, la destination est mécanique, et OpeningLib continue de l'écrire au premier jour.
 */
class ResultAllocationLib extends \financialYear\ResultAllocationCrud {

	/**
	 * Les racines de compte où un résultat peut atterrir.
	 *
	 * Le report à nouveau et les réserves reçoivent la part non distribuée ; les comptes courants
	 * d'associés reçoivent ce qui leur revient en société ; le compte de l'exploitant sert aux
	 * structures qui basculent d'un régime à l'autre. La liste est volontairement courte : ce qui
	 * n'y figure pas n'est pas une destination de résultat mais une autre opération.
	 */
	const DESTINATION_CLASSES = [
		\account\AccountSetting::CAPITAL_AND_RESERVES_CLASS, // 10x : capital, réserves, compte de l'exploitant
		\account\AccountSetting::RETAINED_EARNINGS_CLASS, // 11x : report à nouveau
		\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, // 455x : comptes courants d'associés
	];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['financialYear', 'accountLabel', 'amount'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['amount'];
	}

	public static function getByFinancialYear(FinancialYear $eFinancialYear): \Collection {

		if($eFinancialYear->empty()) {
			return new \Collection();
		}

		$cResultAllocation = ResultAllocation::model()
			->select(ResultAllocation::getSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['accountLabel' => SORT_ASC])
			->getCollection(index: 'accountLabel');

		// Le compte du plan, pour que l'écran affiche l'intitulé sous le numéro : un « 11900000 » nu
		// ne se lit pas. Le plan est lu une fois pour toute la collection, et la propriété descend
		// jusqu'à l'UI, qui n'a donc rien à aller chercher.
		if($cResultAllocation->notEmpty()) {

			$cAccount = \account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear);

			foreach($cResultAllocation as $eResultAllocation) {
				$eResultAllocation['eAccount'] = \account\AccountLib::findByAccountNumber($cAccount, $eResultAllocation['accountLabel']);
			}

		}

		return $cResultAllocation;

	}

	/**
	 * Un compte est-il une destination possible pour le résultat ?
	 *
	 * Sur la racine seule, jamais sur le numéro complet : les structures créent leurs propres
	 * sous-comptes, et 7 d'entre elles tiennent déjà des comptes nominatifs d'associés que rien ne
	 * permet d'énumérer à l'avance.
	 */
	public static function isDestination(string $accountLabel): bool {

		return \account\AccountLabelLib::isFromClasses($accountLabel, array_map(strval(...), self::DESTINATION_CLASSES));

	}

	/**
	 * Le résultat de l'exercice précédent, celui que l'assemblée a à affecter.
	 *
	 * Calculé sur les charges et produits de l'exercice précédent quand il est tenu dans le
	 * logiciel. Sinon, lu sur ce que l'ouverture a porté au compte 12 : c'est le cas de tout
	 * premier exercice tenu ici, dont le précédent n'est qu'une coquille ou n'existe pas, et
	 * dont le bilan d'ouverture porte pourtant un résultat que le rappel et le contrôle de
	 * clôture, qui lisent le compte 12, demandent d'affecter. Sans ce repli, ils renvoyaient
	 * vers un écran qui répondait qu'il n'y avait rien à affecter.
	 *
	 * Ce 12 est le résultat d'un exercice clôturé hors du logiciel, que l'assemblée n'affecte
	 * qu'après la clôture : l'écriture d'affectation tombe donc dans le premier exercice tenu ici.
	 */
	public static function getResult(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious): float {

		if($eFinancialYearPrevious->notEmpty() and \journal\OperationLib::countByFinancialYear($eFinancialYearPrevious) > 0) {
			return \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);
		}

		return \journal\OperationLib::getOpeningResultValue($eFinancialYear);

	}

	/**
	 * La date avant laquelle l'assemblée doit avoir affecté le résultat de l'exercice précédent : six
	 * mois après sa clôture au sens juridique, sa date de fin, et non celle à laquelle son bilan a été
	 * réalisé, qui ferait glisser le délai au profit de qui clôture en retard.
	 *
	 * Cette fin se lit sur l'exercice courant, la veille de son premier jour : c'est la définition même
	 * de l'exercice précédent (FinancialYearLib::getPreviousFinancialYear()), et elle vaut aussi pour
	 * un premier exercice, dont le précédent a été tenu ailleurs mais clôturé quand même.
	 *
	 * Le délai est de six mois à compter de la clôture (article L223-26 du code de commerce, lu le
	 * 14/10/2026) : il s'achève la veille du même jour, six mois après le premier jour de l'exercice
	 * courant. Ajouter six mois à la date de fin déborderait d'un jour pour une clôture au 31 :
	 * 31/12 et six mois font le 31/06, que la date rend en 01/07. Une clôture à la fin d'un mois plus
	 * court (30/09) s'achève ainsi au dernier jour du sixième mois (31/03), comme le retient l'usage :
	 * l'échéance bloque la clôture, et un jour de trop coûte moins que bloquer qui est dans les temps.
	 */
	public static function getDeadline(FinancialYear $eFinancialYear): string {

		return date('Y-m-d', strtotime($eFinancialYear['startDate'].' +6 months -1 day'));

	}

	/**
	 * Ce qu'il reste à affecter : le résultat de l'exercice précédent moins ce qui est déjà réparti.
	 *
	 * Le résultat est pris en valeur absolue. Le sens de l'écriture ne se déduit pas des comptes
	 * choisis mais du signe du résultat : une perte se répartit sur les mêmes comptes qu'un
	 * bénéfice, au débit au lieu du crédit.
	 */
	public static function getRemaining(FinancialYear $eFinancialYear, float $result, \Collection $cResultAllocation): float {

		return round(abs($result) - $cResultAllocation->sum(fn($e) => $e['amount']), 2);

	}

	/**
	 * Ce que l'assemblée d'une société commerciale doit prélever sur le bénéfice pour la réserve
	 * légale : un vingtième au moins du bénéfice de l'exercice, diminué des pertes antérieures, et
	 * plus rien dès que la réserve atteint le dixième du capital social (article L232-10 du code de
	 * commerce, lu le 16/10/2026).
	 *
	 * Le plafond qui ramène le dernier prélèvement à ce qui manque pour atteindre le dixième est
	 * déduit du second alinéa, que le prélèvement « cesse d'être obligatoire » à ce seuil : le texte
	 * ne l'écrit pas. Il ne réduit jamais le dû sous ce que la loi exige, d'où le « au moins » de
	 * l'écran.
	 *
	 * Capital, réserve et pertes antérieures se lisent à l'ouverture de l'exercice, sans les
	 * écritures de l'affectation : une part déjà portée au 1061 ne fait pas tomber ce qui était dû.
	 * Une réserve légale passée au 106 sans sous-compte n'est pas vue, et le dû est alors surestimé.
	 *
	 * @return array{due: float, twentieth: float, capital: float, isFull: bool} vide hors société
	 *   commerciale, au livre des recettes, et quand le bénéfice ne couvre pas les pertes antérieures
	 */
	public static function getLegalReserve(FinancialYear $eFinancialYear, float $result): array {

		if($eFinancialYear->isCommercialCompany() === FALSE or $eFinancialYear->isCashReceipts() or $result <= 0.0) {
			return [];
		}

		$values = \journal\OperationLib::getOpeningValuesByClass($eFinancialYear, [
			\account\AccountSetting::CAPITAL_CLASS,
			\account\AccountSetting::LEGAL_RESERVE_CLASS,
			\account\AccountSetting::LOSS_RETAINED_CLASS,
		]);

		$capital = max($values[\account\AccountSetting::CAPITAL_CLASS], 0.0);
		$reserve = max($values[\account\AccountSetting::LEGAL_RESERVE_CLASS], 0.0);
		$lossRetained = max(-$values[\account\AccountSetting::LOSS_RETAINED_CLASS], 0.0);

		$base = round($result - $lossRetained, 2);

		if($base <= 0.0) {
			return [];
		}

		$twentieth = round($base / 20, 2);

		// Sans capital enregistré, le plafond ne se calcule pas : le vingtième reste dû.
		if($capital === 0.0) {
			return ['due' => $twentieth, 'twentieth' => $twentieth, 'capital' => 0.0, 'isFull' => FALSE];
		}

		$missing = round($capital / 10 - $reserve, 2);

		return [
			'due' => max(min($twentieth, $missing), 0.0),
			'twentieth' => $twentieth,
			'capital' => $capital,
			'isFull' => ($missing <= 0.0),
		];

	}


	/**
	 * Les écritures que produit une affectation : une jambe par destination, plus une jambe qui
	 * solde le compte de résultat.
	 *
	 * Le sens ne se déduit pas des comptes choisis mais du signe du résultat. Un bénéfice est arrivé
	 * au crédit du 120 : on le débite pour l'en sortir, et les destinations sont créditées. Une
	 * perte fait l'inverse. Se tromper de sens laisserait la balance équilibrée tout en doublant le
	 * résultat au lieu de le solder, et rien d'autre ne le signalerait.
	 */
	public static function getOperations(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, float $result, \Collection $cResultAllocation, string $hash): \Collection {

		$cOperation = new \Collection();

		if(round($result, 2) === 0.0 or $cResultAllocation->empty()) {
			return $cOperation;
		}

		$resultClass = ($result >= 0)
			? \account\AccountSetting::PROFIT_RESULT_CLASS
			: \account\AccountSetting::LOSS_RESULT_CLASS;

		$destinationType = ($result >= 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;
		$resultType = ($result >= 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

		$date = self::getOperationDate($eFinancialYear);
		$description = new FinancialYearUi()->getOpeningAffectResult($eFinancialYearPrevious);
		$document = new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		// Le plan de la structure, lu une fois : findByAccountNumber() remonte du compte à huit
		// chiffres vers la classe qui le porte, en retirant les chiffres un à un. askByClass() ne
		// saurait pas le faire — il indexe par classe, et un « 11900000 » n'y est pas une clé.
		$cAccount = \account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear);

		$line = function(string $accountLabel, float $amount, string $type) use ($eFinancialYear, $cAccount, $date, $description, $document, $eJournalCode, $hash): \journal\Operation {

			$accountLabel = \account\AccountLabelLib::pad($accountLabel);
			$eAccount = \account\AccountLib::findByAccountNumber($cAccount, $accountLabel);

			return new \journal\Operation([
				'accountNumber' => $eAccount['class'],
				'accountLabel' => $accountLabel,
				'date' => $date,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => $description,
				'document' => $document,
				'documentDate' => $date,
				'amount' => $amount,
				'type' => $type,
				'financialYear' => $eFinancialYear,
				'hash' => $hash,
				'journalCode' => $eJournalCode,
			]);

		};

		// La jambe du compte de résultat porte la somme des parts et non le résultat lui-même : si
		// l'affectation est partielle, elle ne solde que ce qui a été réparti. L'égalité des deux est
		// une règle de saisie, vérifiée avant d'arriver ici.
		$cOperation->append($line($resultClass, round($cResultAllocation->sum(fn($e) => $e['amount']), 2), $resultType));

		foreach($cResultAllocation as $eResultAllocation) {
			$cOperation->append($line($eResultAllocation['accountLabel'], (float)$eResultAllocation['amount'], $destinationType));
		}

		return $cOperation;

	}

	/**
	 * La date que porteront les écritures.
	 *
	 * Celle du procès-verbal, ou, en entreprise individuelle, le premier jour de l'exercice, faute
	 * d'assemblée à dater.
	 *
	 * Exposée à part pour que la page puisse vérifier que cette date tombe encore dans l'exercice
	 * sans refaire le calcul : deux versions de la même règle divergeraient.
	 */
	public static function getOperationDate(FinancialYear $eFinancialYear): string {

		// En entreprise individuelle il n'y a pas d'assemblée, donc pas de procès-verbal ni de date à
		// respecter : le résultat revient à l'exploitant, et l'écriture se pose au plus tôt.
		return $eFinancialYear->isIndividual()
			? $eFinancialYear['startDate']
			: ($eFinancialYear['allocationDate'] ?? $eFinancialYear['startDate']);

	}

	/**
	 * Enregistre l'affectation : remplace le groupe d'écritures précédent, puis écrit le nouveau.
	 *
	 * Le hash se termine par la lettre des à-nouveaux précédée du marqueur d'affectation. La lettre
	 * finale garde intacts les onze filtres qui lisent le dernier caractère comme « écriture
	 * d'ouverture » ; le marqueur permet à la suppression de vérifier qu'elle ne touche que ça.
	 */
	public static function record(FinancialYear $eFinancialYear, FinancialYear $eFinancialYearPrevious, float $result, \Collection $cResultAllocation): void {

		// Les écritures se construisent avant que l'ancien groupe parte, sans rien lire en base : le
		// nouveau hash est alors connu, et les justificatifs rattachés à l'ancien groupe le suivent au
		// lieu d'être détachés à chaque correction.
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ALLOCATION.\journal\JournalSetting::HASH_LETTER_RETAINED);

		$cOperation = self::getOperations($eFinancialYear, $eFinancialYearPrevious, $result, $cResultAllocation, $hash);

		$hashNew = $cOperation->empty() ? NULL : $hash;

		// Un procès-verbal déposé avant l'enregistrement attendait des écritures à justifier : il
		// entre maintenant dans les justificatifs. Son fichier se contrôle avant la transaction, rien
		// n'étant encore écrit si le module le refuse.
		$eFileAllocation = new File();
		$eProofFile = new \proof\File();

		if($hashNew !== NULL and self::isProofStored(\structure\Structure::getConnected())) {

			$eFileAllocation = FileLib::getByType($eFinancialYear, FileLib::TYPE_ALLOCATION);

			if($eFileAllocation->notEmpty()) {

				$fw = new \FailWatch();

				$eProofFile = self::prepareProofFile(FileLib::getContent($eFileAllocation));

				$fw->validate();

			}

		}

		ResultAllocation::model()->beginTransaction();

		$cResultAllocationExisting = self::getByFinancialYear($eFinancialYear);

		// Les écritures du groupe précédent partent en premier : les nouvelles les remplacent, et
		// les laisser doublerait l'affectation au lieu de la corriger. Toutes les lignes portent le
		// même hash : après le premier appel, plus rien ne lui est rattaché.
		foreach($cResultAllocationExisting as $eResultAllocationExisting) {

			if($eResultAllocationExisting['hash'] !== NULL) {
				\journal\OperationLib::deleteResultAllocation($eResultAllocationExisting['hash'], $hashNew);
			}

		}

		foreach($cOperation as $eOperation) {
			\journal\OperationLib::create($eOperation);
		}

		foreach($cResultAllocation as $eResultAllocation) {

			$accountLabel = $eResultAllocation['accountLabel'];

			// UNIQUE(financialYear, accountLabel) : une destination déjà enregistrée se met à jour,
			// elle ne se réinsère pas. L'appelant peut très bien avoir construit un élément neuf sans
			// savoir qu'une ligne existait — c'est le Lib qui doit le savoir, pas lui.
			$eResultAllocationSaved = $cResultAllocationExisting->offsetExists($accountLabel)
				? $cResultAllocationExisting[$accountLabel]
				: $eResultAllocation;

			$eResultAllocationSaved['amount'] = $eResultAllocation['amount'];
			$eResultAllocationSaved['hash'] = $hashNew;

			// Une liste de noms, pas extracts() : Crud::update() fait ->select($properties)->update($e).
			if($eResultAllocationSaved->exists()) {
				self::update($eResultAllocationSaved, ['amount', 'hash']);
			} else {
				self::create($eResultAllocationSaved);
			}

		}

		// Les destinations retirées de l'écran. Leurs écritures sont déjà parties avec le groupe ;
		// sans cette boucle, leur ligne resterait et réapparaîtrait au prochain affichage, avec un
		// hash qui ne désigne plus rien.
		foreach($cResultAllocationExisting as $accountLabel => $eResultAllocationExisting) {

			if($cResultAllocation->offsetExists($accountLabel) === FALSE) {
				parent::delete($eResultAllocationExisting);
			}

		}

		// En dernier : ProofLib::create() écrit le fichier sur le stockage, et un rollback venu après
		// laisserait ce fichier sans sa ligne. Son échec fait échouer l'affectation entière, son
		// rollBack() remettant toute la pile de transactions à zéro.
		if($eFileAllocation->notEmpty()) {

			self::attachProofFile($eProofFile, $hashNew, $eFileAllocation['name']);

			FileLib::deleteByType($eFinancialYear, FileLib::TYPE_ALLOCATION);

		}

		ResultAllocation::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_ALLOCATION, [
			'financialYear' => $eFinancialYear,
			'result' => $result,
			'nAccount' => $cResultAllocation->count(),
		]);

	}


	/**
	 * Le procès-verbal d'affectation entre dans les justificatifs quand la structure les tient ; sinon il
	 * reste une pièce de l'exercice, dans FileLib, comme avant eux. La seule question que se posent le
	 * dépôt, l'écran, le téléchargement, la suppression et l'enregistrement de l'affectation.
	 */
	public static function isProofStored(\structure\Structure $eStructure): bool {
		return ($eStructure->acceptProof() and new \proof\Proof()->acceptCreate());
	}

	/**
	 * Le groupe d'écritures de l'affectation, commun à toutes ses lignes. NULL tant qu'elle n'en a écrit
	 * aucun, et pour une affectation reprise d'un FEC, qui n'a pas de ligne ici.
	 */
	public static function getHash(FinancialYear $eFinancialYear): ?string {

		$eResultAllocation = ResultAllocation::model()
			->select(['hash'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('!=', NULL)
			->get();

		return $eResultAllocation->empty() ? NULL : $eResultAllocation['hash'];

	}

	/**
	 * Le rattachement du procès-verbal au groupe d'écritures de l'affectation, avec son justificatif, vide
	 * s'il n'y en a pas. Le dernier rattaché : l'écran n'en montre qu'un, et un remplacement dont la
	 * suppression a été refusée laisse l'ancien rattaché à côté du nouveau.
	 */
	public static function getProofOperation(FinancialYear $eFinancialYear): \proof\Operation {

		$hash = self::getHash($eFinancialYear);

		if($hash === NULL) {
			return new \proof\Operation();
		}

		$cProofOperation = \proof\OperationLib::getByHash($hash);

		return $cProofOperation->empty() ? new \proof\Operation() : $cProofOperation->last();

	}

	/**
	 * Le fichier du procès-verbal, tel que les justificatifs le recevraient. Il passe le contrôle du
	 * module, qui refuse tout autre format que PDF, JPEG ou PNG (décidé le 17/10/2026) : ses
	 * refus vont au FailWatch de l'appelant. Un document déjà déposé revient avec son justificatif, pour
	 * être rattaché au lieu d'être refusé comme doublon. Il se cherche sur le contenu que le contrôle a
	 * rendu, et non sur celui qui a été envoyé : un PDF ou un PNG est recompressé avant d'être stocké,
	 * et l'empreinte gardée est la sienne.
	 */
	public static function prepareProofFile(?string $content): \proof\File {

		$l = new \PropertyList('create', 'attach');

		$eFile = new \proof\File();
		$eFile->build(['content'], ['content' => $content], $l);

		if($l->isBuilt('content')) {

			$eFileExisting = \proof\FileLib::getByContent($eFile['content']);

			if($eFileExisting->notEmpty() and $eFileExisting['hash'] !== NULL) {
				return $eFileExisting;
			}

		}

		return $eFile;

	}

	/**
	 * Dépose le procès-verbal d'une structure qui tient les justificatifs. Tant que l'affectation n'a pas
	 * d'écriture à justifier, il attend dans les pièces de l'exercice, tel qu'envoyé, et record() le
	 * transférera en le repassant par prepareProofFile().
	 *
	 * Déposé sur un procès-verbal déjà rattaché, il le remplace, dans la même transaction : le nouveau se
	 * rattache, l'ancien est détaché par detachProof(). Le même document redéposé ne remplace rien : il est
	 * déjà rattaché. L'appelant passe le rattachement à remplacer, celui de getProofOperation(), après avoir
	 * vérifié le droit de le supprimer, comme pour deleteProof().
	 */
	public static function storeProof(FinancialYear $eFinancialYear, \proof\Operation $eProofOperationReplaced, \proof\File $eProofFile, string $content, string $name): void {

		$hash = self::getHash($eFinancialYear);

		if($hash === NULL) {
			FileLib::save($eFinancialYear, FileLib::TYPE_ALLOCATION, $name, $content);
			return;
		}

		if(
			$eProofOperationReplaced->notEmpty() and
			$eProofFile->exists() and
			$eProofFile['proof']->is($eProofOperationReplaced['proof'])
		) {
			$eProofOperationReplaced = new \proof\Operation();
		}

		ResultAllocation::model()->beginTransaction();

			self::attachProofFile($eProofFile, $hash, $name);

			// Une pièce déposée avant que la structure tienne les justificatifs ne doit pas survivre au
			// procès-verbal qui la remplace.
			FileLib::deleteByType($eFinancialYear, FileLib::TYPE_ALLOCATION);

			if($eProofOperationReplaced->notEmpty()) {
				self::detachProof($eProofOperationReplaced);
			}

		ResultAllocation::model()->commit();

		// Un justificatif supprimé sans corbeille n'efface ses fichiers qu'une fois toute transaction validée
		\media\ProofFileLib::deleteFiles();

	}

	/**
	 * Détache le procès-verbal remplacé, et ne le met à la corbeille que si rien d'autre ne le cite
	 * (arbitrage du 18/10/2026) : remplacer change la pièce de l'affectation, sans demander
	 * la disparition du document. Rattaché à un autre groupe ou cité par une demande de remboursement, il
	 * y reste, et le remplacement n'échoue pas.
	 */
	private static function detachProof(\proof\Operation $eProofOperation): void {

		\proof\OperationLib::delete($eProofOperation);

		\proof\ProofLib::deleteIfFree($eProofOperation['proof']);

	}

	/**
	 * Supprime le procès-verbal depuis l'écran d'affectation : il est détaché, puis supprimé. ProofLib::delete()
	 * refuse sans exception, après avoir validé sa propre transaction, quand le justificatif est cité ou
	 * rattaché ailleurs : le statut relu dit alors s'il est parti, et le détachement s'annule s'il ne
	 * l'est pas, pour qu'un procès-verbal ne reste jamais détaché sans avoir été supprimé.
	 */
	public static function deleteProof(\proof\Operation $eProofOperation): void {

		$eProof = $eProofOperation['proof'];

		ResultAllocation::model()->beginTransaction();

			\proof\OperationLib::delete($eProofOperation);

			\proof\ProofLib::delete($eProof);

			$eProofDeleted = \proof\Proof::model()
				->select(['status'])
				->whereId($eProof)
				->get();

			if($eProofDeleted->notEmpty() and $eProofDeleted['status'] === \proof\Proof::ACTIVE) {
				ResultAllocation::model()->rollBack();
				return;
			}

		ResultAllocation::model()->commit();

		// Comme dans storeProof() : les fichiers d'un justificatif supprimé sans corbeille attendent ce commit
		\media\ProofFileLib::deleteFiles();

	}

	/**
	 * Rattache le procès-verbal au groupe d'écritures, en créant son justificatif s'il n'existe pas encore.
	 * Il n'est pas lu : ni tiers, ni montant, ni TVA à en tirer.
	 */
	private static function attachProofFile(\proof\File $eProofFile, string $hash, string $name): void {

		if($eProofFile->exists()) {

			$eProof = $eProofFile['proof'];

			if(\proof\OperationLib::exists($eProof, $hash)) {
				return;
			}

		} else {

			$fw = new \FailWatch();

			$eProof = new \proof\Proof([
				'eStructure' => \structure\Structure::getConnected(),
			]);
			$eProof->build(\proof\ProofLib::getPropertiesCreate(), ['fileName' => $name], new \PropertyList('create'));

			$fw->validate();

			\proof\ProofLib::create($eProof, $eProofFile, read: FALSE, generated: TRUE);

		}

		$fw = new \FailWatch();

		$eProofOperation = new \proof\Operation();
		$eProofOperation->build(\proof\OperationLib::getPropertiesCreate(), [
			'proof' => $eProof['id'],
			'hash' => $hash,
		]);

		$fw->validate();

		\proof\OperationLib::create($eProofOperation);

	}

}
?>
