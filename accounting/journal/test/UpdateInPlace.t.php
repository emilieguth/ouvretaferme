<?php
namespace journal;

/**
 * Modifier une écriture sans détruire ce qui la désigne.
 *
 * Jusqu'ici, toute modification passait par deleteByHash() puis une recréation complète sous un
 * nouveau hash : les identifiants changeaient à chaque correction, et tout ce qui les désignait
 * devait être rattrapé à la main — rattachements d'immobilisation repris par rang de formulaire,
 * reports supprimés, createdAt et createdBy réécrits, PieceRef du FEC renuméroté.
 *
 * Le partage retenu est celui de l'identité, pas celui de la nature du changement : une ligne du
 * formulaire désigne une écriture précise par son champ caché, elle se réécrit quel que soit ce qui
 * change ; l'écriture de TVA, la contrepartie d'autoliquidation et la régularisation d'acompte ne
 * sont désignées par rien, elles se recalculent intégralement.
 *
 * Les deux versants comptent autant l'un que l'autre : ce qui doit survivre, et ce qui doit
 * continuer de passer par la reconstruction. Une détection trop large laisserait une écriture de
 * TVA périmée derrière un changement de montant.
 *
 * Lancement : dev/test package=journal file=UpdateInPlace
 */
class UpdateInPlaceTest extends \bank\BankFixtureTest {

	/** Un compte de charge qui appelle de la TVA au plan de la structure de référence. */
	const ACCOUNT_VAT = '601';
	const LABEL_VAT = '60110000';

	/** Un compte d'immobilisation, pour les rattachements. */
	const ACCOUNT_ASSET = '215';
	const LABEL_ASSET = '21540000';

	/** Un compte d'acompte client, qui porte une classe de TVA au plan de la structure de référence. */
	const ACCOUNT_DEPOSIT = '4191';
	const LABEL_DEPOSIT = '41910000';

	/**
	 * L'allocation bancaire des cas de banque, la même que celle de CashflowUpdateTest : un salaire
	 * débité, posé par le décor bancaire dans la transaction de la méthode.
	 */
	const AMOUNT_ALLOCATION = -2048.93;

	/** Le cœur : corriger un libellé garde l'écriture, son identifiant et sa date de création. */
	public function testCorrectingALabelKeepsTheOperation(): void {

		$eOperation = $this->createOperation();

		$cOperation = $this->update($eOperation, ['description' => 'TEST libellé corrigé']);

		$this->assertEquals(1, $cOperation->count(), 'le groupe garde sa seule écriture');

		$eOperationUpdated = OperationLib::getById($eOperation['id']);

		$this->assertEquals(TRUE, $eOperationUpdated->exists(), 'l\'écriture n\'a pas été détruite');
		$this->assertEquals('TEST libellé corrigé', $eOperationUpdated['description'], 'le libellé est corrigé');
		$this->assertEquals($eOperation['hash'], $eOperationUpdated['hash'], 'le hash ne change plus');
		$this->assertEquals($eOperation['createdAt'], $eOperationUpdated['createdAt'], 'la date de création est celle de la saisie');

	}

	/**
	 * Le gain de l'hybride sur l'étape précédente : le montant décide de ce que le groupe contient,
	 * et il se change pourtant sans détruire la ligne qui le porte.
	 */
	public function testChangingTheAmountKeepsTheOperation(): void {

		$eOperation = $this->createOperation();

		$this->update($eOperation, ['description' => 'TEST montant'], amount: 250.00);

		$eOperationUpdated = OperationLib::getById($eOperation['id']);

		$this->assertEquals(TRUE, $eOperationUpdated->exists(), 'l\'écriture est toujours là');
		$this->assertEquals(250.00, (float)$eOperationUpdated['amount'], 'avec le montant saisi');
		$this->assertEquals($eOperation['createdAt'], $eOperationUpdated['createdAt'], 'et sa date de création');

	}

	/** Le compte aussi, alors qu'il décide de l'existence même de l'écriture de TVA. */
	public function testChangingTheAccountKeepsTheOperation(): void {

		$eOperation = $this->createOperation();

		$this->update($eOperation, ['description' => 'TEST compte'], accountNumber: '606', accountLabel: '60640000');

		$eOperationUpdated = OperationLib::getById($eOperation['id']);

		$this->assertEquals(TRUE, $eOperationUpdated->exists(), 'l\'écriture est toujours là');
		$this->assertEquals('60640000', $eOperationUpdated['accountLabel'], 'sur le nouveau compte');

	}

	/**
	 * L'autre moitié du partage : ce que le produit dérive est jetable, donc recalculé.
	 *
	 * L'écriture de TVA change d'identifiant à chaque modification, et c'est voulu — rien ne la
	 * désigne. Ce qui doit tenir, c'est qu'elle reflète la ligne après coup, et qu'il n'en reste
	 * jamais deux.
	 */
	public function testVatOperationIsRecomputed(): void {

		$eOperation = $this->createOperation(vatValue: 20.00);

		$eOperationVat = $this->getVatOperation($eOperation);

		$this->assertEquals(TRUE, $eOperationVat->exists(), 'la saisie a bien produit une écriture de TVA');
		$this->assertEquals(20.00, (float)$eOperationVat['amount'], 'du montant saisi');

		$this->update($eOperation, ['description' => 'TEST TVA recalculée'], vatValue: 35.00);

		$eOperationVatAfter = $this->getVatOperation($eOperation);

		$this->assertEquals(1, $this->countVatOperations($eOperation), 'il n\'en reste qu\'une');
		$this->assertEquals(35.00, (float)$eOperationVatAfter['amount'], 'au nouveau montant');
		$this->assertEquals('TEST TVA recalculée', $eOperationVatAfter['description'], 'et au libellé corrigé');
		$this->assertEquals($eOperation['hash'], $eOperationVatAfter['hash'], 'dans le groupe de sa ligne');

	}

	/** Ramener la TVA à zéro fait disparaître l'écriture dérivée, sans toucher à la ligne. */
	public function testRemovingVatRemovesTheDerivedOperation(): void {

		$eOperation = $this->createOperation(vatValue: 20.00);

		$this->assertEquals(1, $this->countVatOperations($eOperation), 'la TVA est là au départ');

		$this->update($eOperation, ['description' => 'TEST sans TVA'], vatValue: 0.0);

		$this->assertEquals(0, $this->countVatOperations($eOperation), 'elle a disparu');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'la ligne, non');

	}

	/** Et symétriquement : l'ajouter la fait naître. */
	public function testAddingVatCreatesTheDerivedOperation(): void {

		$eOperation = $this->createOperation();

		$this->assertEquals(0, $this->countVatOperations($eOperation), 'pas de TVA au départ');

		$this->update($eOperation, ['description' => 'TEST avec TVA'], vatValue: 12.00);

		$this->assertEquals(1, $this->countVatOperations($eOperation), 'elle est née');
		$this->assertEquals(12.00, (float)$this->getVatOperation($eOperation)['amount'], 'au montant saisi');

	}

	/** La pièce comptable entraîne sa date, qui n'est pas saisie mais dérivée. */
	public function testDocumentDateFollowsTheDocument(): void {

		$eOperation = $this->createOperation();

		$this->update($eOperation, ['document' => 'FA-2026-042']);

		$eOperationUpdated = OperationLib::getById($eOperation['id']);

		$this->assertEquals('FA-2026-042', $eOperationUpdated['document'], 'la pièce est enregistrée');
		$this->assertEquals($eOperation['date'], $eOperationUpdated['documentDate'], 'sa date suit celle de l\'écriture');

		$this->update($eOperation, ['document' => '']);

		$this->assertEquals(NULL, OperationLib::getById($eOperation['id'])['document'], 'vider la pièce est un geste valide');

	}

	/**
	 * Le bénéfice concret, et la raison d'être de OperationAssetLib::restore() : un rattachement
	 * d'immobilisation n'a plus besoin d'être repris, il n'a jamais été détruit.
	 */
	public function testAssetLinkSurvivesWithoutBeingRestored(): void {

		$eOperation = $this->createOperation(accountNumber: self::ACCOUNT_ASSET, accountLabel: self::LABEL_ASSET);
		$eAsset = $this->createAsset();

		$this->attach($eOperation, $eAsset, OperationAsset::MATCH);

		$this->update($eOperation, ['description' => 'TEST immo conservée']);

		$cOperationAsset = $this->getLinks($eAsset);

		$this->assertEquals(1, $cOperationAsset->count(), 'le rattachement est là');
		$this->assertEquals($eOperation['id'], $cOperationAsset->first()['operation']['id'], 'et pointe toujours sur la même écriture');

	}

	/**
	 * Le champ du formulaire reste le maître du rattachement qu'il affiche : le vider détache.
	 *
	 * C'est le seul endroit où une écriture réécrite perd des liens, et seulement ceux que le champ
	 * pilote. Sans la suppression préalable, un champ changé ajouterait un second lien au lieu de
	 * déplacer le premier.
	 */
	public function testAssetFieldStillDrivesTheLink(): void {

		$eOperation = $this->createOperation(accountNumber: self::ACCOUNT_ASSET, accountLabel: self::LABEL_ASSET);
		$eAsset = $this->createAsset();

		$this->attach($eOperation, $eAsset, OperationAsset::MATCH);

		$this->update($eOperation, ['description' => 'TEST immo détachée'], asset: '');

		$this->assertEquals(0, $this->getLinks($eAsset)->count(), 'le champ vidé a détaché');
		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'sans toucher à l\'écriture');

	}

	/**
	 * Le défaut que la reconstruction laissait passer : une écriture déjà rattachée était annoncée
	 * comme restant à rattacher, et l'écran proposait de créer une fiche qui existait.
	 *
	 * acceptAttachAsset() répond oui quand la clé cOperationAsset est absente — le cas d'une saisie
	 * neuve, où la question ne se pose pas encore. Les écritures que la reconstruction venait
	 * d'insérer n'avaient pas cette clé, alors que restore() leur avait rendu leurs liens juste avant.
	 * Mesuré à l'écran le 2026-08-23 : après une modification, le livre-journal redirigeait sur
	 * needsAsset=1 et le filtre « Immobilisation sans fiche » n'affichait plus rien.
	 *
	 * Le test porte sur la cause et non sur le chemin qui y menait : c'est restore() qui doit laisser
	 * l'écriture en état de répondre, et il le doit quel que soit l'appelant.
	 */
	public function testRestoredLinksLeaveTheOperationAbleToAnswer(): void {

		$eOperation = $this->createOperation(accountNumber: self::ACCOUNT_ASSET, accountLabel: self::LABEL_ASSET);
		$eAsset = $this->createAsset();

		$this->attach($eOperation, $eAsset, OperationAsset::MATCH);

		$cOperationAsset = $this->getLinks($eAsset);

		// L'écriture telle que la reconstruction la produit : celle qui remplace la précédente, donc une
		// autre ligne en base, fraîchement insérée et sans la clé.
		$eOperationRebuilt = $this->createOperation(accountNumber: self::ACCOUNT_ASSET, accountLabel: self::LABEL_ASSET);
		unset($eOperationRebuilt['cOperationAsset']);

		$this->assertEquals(TRUE, $eOperationRebuilt->acceptAttachAsset(), 'sans la clé, elle se déclare à rattacher');

		OperationAssetLib::restore($eOperationRebuilt, $cOperationAsset);

		$this->assertEquals(FALSE, $eOperationRebuilt->acceptAttachAsset(), 'une fois ses liens rendus, elle ne se déclare plus à rattacher');

		// createFromSelection() doit en faire autant, y compris quand elle ne pose aucun lien : la
		// collection vide dit « je n'ai rien », l'absence de clé dit « je ne sais pas ».
		$eOperationSelected = $this->createOperation(accountNumber: self::ACCOUNT_ASSET, accountLabel: self::LABEL_ASSET);
		unset($eOperationSelected['cOperationAsset']);

		OperationAssetLib::createFromSelection($eOperationSelected, NULL);

		$this->assertEquals(TRUE, isset($eOperationSelected['cOperationAsset']), 'la clé est posée même sans rattachement');

	}

	/**
	 * Ajouter une ligne ne détruit plus le groupe.
	 *
	 * Le formulaire ne pose le champ caché que sur les lignes qui existent déjà : la ligne ajoutée ne
	 * désigne rien, donc elle naît, pendant que les autres se réécrivent. Le mécanisme était là avant
	 * ce test — une ligne sans identifiant passait déjà par l'insert — et c'est la garde sur le nombre
	 * d'identifiants qui l'interdisait.
	 */
	public function testAddingALineKeepsTheExistingOnes(): void {

		$eOperation = $this->createOperation();

		$input = $this->buildInput($eOperation, ['description' => 'TEST ligne conservée']);
		$input['date'][1] = $eOperation['date'];
		$input['accountNumber'][1] = '606';
		$input['accountLabel'][1] = '60640000';
		$input['description'][1] = 'TEST ligne ajoutée';
		$input['document'][1] = '';
		$input['thirdParty'][1] = '';
		$input['type'][1] = Operation::CREDIT;
		$input['amount'][1] = 40.00;
		$input['vatRate'][1] = 0;
		$input['vatValue'][1] = 0.0;

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

		$this->assertEquals(2, $cOperation->count(), 'le groupe compte désormais deux écritures');

		$eOperationKept = OperationLib::getById($eOperation['id']);

		$this->assertEquals(TRUE, $eOperationKept->exists(), 'la ligne d\'origine garde son identifiant');
		$this->assertEquals('TEST ligne conservée', $eOperationKept['description'], 'et sa correction');
		$this->assertEquals($eOperation['createdAt'], $eOperationKept['createdAt'], 'et sa date de création');

		$eOperationAdded = $cOperation->find(fn($e) => $e['description'] === 'TEST ligne ajoutée')->first();

		$this->assertEquals(TRUE, $eOperationAdded !== NULL and $eOperationAdded->notEmpty(), 'la ligne ajoutée existe');
		$this->assertEquals($eOperation['hash'], $eOperationAdded['hash'], 'dans le même groupe');
		$this->assertEquals(40.00, (float)$eOperationAdded['amount'], 'au montant saisi');

	}

	/** Un rattachement d'immobilisation survit à l'ajout d'une ligne à côté de lui. */
	public function testAddingALineKeepsTheAssetLink(): void {

		$eOperation = $this->createOperation(accountNumber: self::ACCOUNT_ASSET, accountLabel: self::LABEL_ASSET);
		$eAsset = $this->createAsset();

		$this->attach($eOperation, $eAsset, OperationAsset::MATCH);

		$input = $this->buildInput($eOperation, ['description' => 'TEST immo et ligne ajoutée']);
		$input['date'][1] = $eOperation['date'];
		$input['accountNumber'][1] = '606';
		$input['accountLabel'][1] = '60640000';
		$input['description'][1] = 'TEST ligne ajoutée';
		$input['document'][1] = '';
		$input['thirdParty'][1] = '';
		$input['type'][1] = Operation::CREDIT;
		$input['amount'][1] = 40.00;
		$input['vatRate'][1] = 0;
		$input['vatValue'][1] = 0.0;

		OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

		$cOperationAsset = $this->getLinks($eAsset);

		$this->assertEquals(1, $cOperationAsset->count(), 'le rattachement est là');
		$this->assertEquals($eOperation['id'], $cOperationAsset->first()['operation']['id'], 'sur la même écriture qu\'avant');

	}

	/**
	 * Retirer une ligne la supprime, avec tout ce qu'elle portait.
	 *
	 * Une ligne retirée du formulaire laisse dans le groupe une écriture dont plus rien ne poste
	 * l'identifiant. Elle disparaît, et ses rattachements d'immobilisation comme ses reports partent
	 * avec elle : les mêmes cascades que la suppression d'un groupe entier, sans quoi ce chantier
	 * recréerait l'orphelin qu'il a commencé par corriger.
	 */
	public function testRemovingALineDeletesIt(): void {

		$eOperation = $this->createOperation();
		$eOperationRemoved = $this->createOperation();

		Operation::model()->update($eOperationRemoved, ['hash' => $eOperation['hash']]);

		$this->assertEquals(2, OperationLib::getByHash($eOperation['hash'])->count(), 'le groupe compte deux lignes');

		// Le formulaire n'en poste qu'une : la seconde a été retirée.
		$this->update($eOperation, ['description' => 'TEST ligne retirée']);

		$this->assertEquals(TRUE, OperationLib::getById($eOperation['id'])->exists(), 'la ligne gardée garde son identifiant');
		$this->assertEquals(FALSE, OperationLib::getById($eOperationRemoved['id'])->exists(), 'la ligne retirée a disparu');
		$this->assertEquals(1, OperationLib::getByHash($eOperation['hash'])->count(), 'le groupe n\'en compte plus qu\'une');

	}

	/**
	 * Le filet : une ligne rattachée ne se retire pas, quel que soit le mode du rattachement.
	 *
	 * Le verrou historique ne visait que le mode ADD, celui qui a fait la valeur brute, et c'était
	 * raisonné pour la suppression d'un groupe entier — l'écart qui en résulte est celui que le contrôle
	 * de clôture sait nommer. Retirer une seule ligne d'une cession produit autre chose : une cession à
	 * moitié écrite, que rien n'attend. Mesuré le 2026-08-23 sur l'immobilisation 98, déclarée vendue
	 * avec un amortissement au journal mais ni VNC ni sortie du bilan.
	 */
	public function testRemovingALinkedLineIsRefused(): void {

		foreach([OperationAsset::MATCH, OperationAsset::DISPOSAL, OperationAsset::AMORTIZATION, OperationAsset::ADD] as $mode) {

			$eOperation = $this->createOperation();
			$eOperationRemoved = $this->createOperation(accountNumber: self::ACCOUNT_ASSET, accountLabel: self::LABEL_ASSET);
			$eAsset = $this->createAsset();

			Operation::model()->update($eOperationRemoved, ['hash' => $eOperation['hash']]);
			$this->attach($eOperationRemoved, $eAsset, $mode);

			$fw = new \FailWatch();

			$this->update($eOperation, ['description' => 'TEST retrait refusé '.$mode]);

			$this->assertEquals(TRUE, $fw->ko(), $mode.' : le retrait est refusé');
			$this->assertEquals(TRUE, OperationLib::getById($eOperationRemoved['id'])->exists(), $mode.' : la ligne est intacte');
			$this->assertEquals(1, $this->getLinks($eAsset)->count(), $mode.' : son rattachement aussi');

		}

	}

	/**
	 * Un groupe que la validation ou une déclaration de TVA a figé ne se réécrit plus, même par un formulaire ouvert
	 * avant. Figée, la ligne postée l'est comme celle que le formulaire ne poste pas : le groupe se juge entier.
	 */
	public function testFrozenGroupIsRefused(): void {

		foreach(['number', 'vatDeclaration'] as $property) {

			foreach(['postée', 'voisine'] as $line) {

				$eOperation = $this->createOperation();
				$eOperationNeighbour = $this->createOperation();

				Operation::model()->update($eOperationNeighbour, ['hash' => $eOperation['hash']]);

				$eOperationFrozen = ($line === 'postée') ? $eOperation : $eOperationNeighbour;

				// Posé à la main : les deux lignes d'un groupe se valident et se déclarent ensemble, et ce cas veut les séparer
				Operation::model()
					->whereId($eOperationFrozen['id'])
					->update([$property => 999999]);

				$fw = new \FailWatch();

				$cOperation = $this->update($eOperation, ['description' => 'TEST écriture figée'], amount: 777.0);

				$case = $property.', ligne '.$line;

				$this->assertEquals(TRUE, $fw->has('Operation::notUpdatable'), $case.' : la modification est refusée');
				$this->assertEquals(TRUE, $cOperation->empty(), $case.' : aucune écriture rendue');
				$this->assertEquals(2, OperationLib::getByHash($eOperation['hash'])->count(), $case.' : le groupe est entier');

				$eOperationAfter = OperationLib::getById($eOperation['id']);

				$this->assertEquals(100.0, (float)$eOperationAfter['amount'], $case.' : le montant n\'a pas bougé');
				$this->assertEquals($eOperation['description'], $eOperationAfter['description'], $case.' : le libellé non plus');

			}

		}

	}

	/** Le même refus pour une ligne qui porte un report. */
	public function testRemovingALineWithADeferralIsRefused(): void {

		$eOperation = $this->createOperation();
		$eOperationRemoved = $this->createOperation();

		Operation::model()->update($eOperationRemoved, ['hash' => $eOperation['hash']]);

		$eOperationRemoved = OperationLib::getById($eOperationRemoved['id']);

		DeferralLib::create(new Deferral([
			'type' => Deferral::CHARGE,
			'financialYear' => $eOperationRemoved['financialYear'],
			'operation' => $eOperationRemoved,
			'startDate' => $eOperationRemoved['date'],
			'endDate' => date('Y-m-d', strtotime($eOperationRemoved['financialYear']['endDate'].' + 6 months')),
			'amount' => 50.00,
			'status' => Deferral::RECORDED,
		]));

		$fw = new \FailWatch();

		$this->update($eOperation, ['description' => 'TEST retrait avec report']);

		$this->assertEquals(TRUE, $fw->ko(), 'le retrait est refusé');
		$this->assertEquals(TRUE, OperationLib::getById($eOperationRemoved['id'])->exists(), 'la ligne est intacte');

	}

	/**
	 * Le témoin : sans rattachement, le retrait passe toujours. Sans lui, une garde trop large
	 * bloquerait tout retrait sans que rien ne le signale.
	 */
	public function testRemovingAnUnlinkedLineStillWorks(): void {

		$eOperation = $this->createOperation();
		$eOperationRemoved = $this->createOperation();

		Operation::model()->update($eOperationRemoved, ['hash' => $eOperation['hash']]);

		$this->update($eOperation, ['description' => 'TEST retrait sans lien']);

		$this->assertEquals(FALSE, OperationLib::getById($eOperationRemoved['id'])->exists(), 'la ligne sans rattachement est bien retirée');

	}

	/**
	 * L'allocation d'une opération bancaire, cas majoritaire des modifications : 8 118 groupes sur
	 * les 11 480 que le formulaire peut modifier, mesuré le 2026-08-23 sur les 427 bases comptables.
	 *
	 * La contrepartie de banque n'appartient à aucune ligne du formulaire et ne désigne aucune ligne
	 * par `operation` : c'est le critère de désignation, et non celui de la parenté, qui la range
	 * parmi les jetables. Son montant se recalcule depuis le relevé, ce qui exige que l'ancienne soit
	 * partie avant — getReconciliationMissing() la compterait encore et rendrait zéro.
	 *
	 * Le groupe de référence est réel et non posé par le test : construire une opération bancaire
	 * complète demanderait un compte bancaire et un rapprochement, et CashflowUpdateTest s'appuie déjà
	 * sur le même. Les assertions de tête disent ce qu'il doit être, pour qu'une dérive des données se
	 * lise comme telle et non comme un échec du code.
	 */
	public function testBankAllocationKeepsItsLines(): void {

		if($this->requireAllocationDecor(self::AMOUNT_ALLOCATION) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(self::AMOUNT_ALLOCATION);
		$hash = $this->getAllocationHash($eCashflow);

		$this->assertEquals(TRUE, $eCashflow->notEmpty(), 'l\'opération bancaire du décor existe');

		$cOperationHash = OperationLib::getByHash($hash);

		$this->assertEquals(2, $cOperationHash->count(), 'son groupe porte une ligne et sa contrepartie de banque');

		[$eOperationLine, $eOperationBank] = $this->splitAllocation($cOperationHash);

		$input = $this->buildBankInput($eCashflow, $eOperationLine, 'TEST bancaire corrigé');

		$this->assertEquals(TRUE, OperationLib::acceptUpdateInPlace($cOperationHash, $input, $eCashflow), 'le chemin en place accepte l\'allocation bancaire');

		$cOperation = OperationLib::prepareOperations($this->eStructure, $input, 'update', $eCashflow);

		$eOperationLineAfter = OperationLib::getById($eOperationLine['id']);

		$this->assertEquals(TRUE, $eOperationLineAfter->exists(), 'la ligne garde son identifiant');
		$this->assertEquals('TEST bancaire corrigé', $eOperationLineAfter['description'], 'et porte la correction');
		$this->assertEquals($eOperationLine['createdAt'], $eOperationLineAfter['createdAt'], 'sa date de création est celle de la saisie');
		$this->assertEquals($hash, $eOperationLineAfter['hash'], 'le hash ne change plus');

		$this->assertEquals(FALSE, OperationLib::getById($eOperationBank['id'])->exists(), 'la contrepartie de banque, elle, est refaite');

		[, $eOperationBankAfter] = $this->splitAllocation($cOperation);

		$this->assertEquals(round(abs($eCashflow['amount']), 2), round((float)$eOperationBankAfter['amount'], 2), 'au montant du relevé, et non à zéro');

		// Le lien de la ligne n'a pas été refait : il n'en existe qu'un, et c'est le même qu'avant.
		$this->assertEquals(1, OperationCashflow::model()->whereOperation($eOperationLine['id'])->count(), 'la ligne garde son unique lien vers l\'opération bancaire');
		$this->assertEquals(1, OperationCashflow::model()->whereOperation($eOperationBankAfter['id'])->count(), 'la contrepartie neuve a le sien');

	}

	/**
	 * Une ligne d'une opération bancaire se retire depuis le formulaire de cette opération, quand celles qui restent
	 * couvrent le relevé : c'est le cas d'une ligne à zéro, ajoutée par erreur. La retirer laisse la contrepartie
	 * au montant du relevé. Une ligne qui porte une part du montant ne se retire pas seule, et hors de
	 * l'opération bancaire le lien protège toujours la ligne.
	 */
	public function testRemovingALineFromItsBankOperation(): void {

		if($this->requireAllocationDecor(self::AMOUNT_ALLOCATION) === FALSE) {
			return;
		}

		foreach([
			'ligne à zéro' => [0.0, TRUE, NULL],
			'ligne qui porte une part du montant' => [48.93, TRUE, 'Operation::cashflow.unbalanced'],
			'ligne à zéro, hors de l\'opération bancaire' => [0.0, FALSE, 'Operation::removeLinkedToCashflow'],
		] as $case => [$amountRemoved, $fromCashflow, $refusal]) {

			$eCashflow = $this->createAllocatedCashflow(self::AMOUNT_ALLOCATION);
			$hash = $this->getAllocationHash($eCashflow);

			[$eOperationLine] = $this->splitAllocation(OperationLib::getByHash($hash));

			$input = $this->buildBankInput($eCashflow, $eOperationLine, 'TEST ligne gardée');
			$input['amount'][0] = round($input['amount'][0] - $amountRemoved, 2);

			// La seconde ligne, sans identifiant : celle que « Ajouter une autre écriture » pose
			$inputAdded = $input;

			foreach(['date', 'accountNumber', 'accountLabel', 'document', 'thirdParty', 'type', 'vatRate', 'vatRule', 'vatValue'] as $property) {
				$inputAdded[$property][1] = $input[$property][0];
			}

			$inputAdded['description'][1] = 'TEST ligne retirée';
			$inputAdded['amount'][1] = $amountRemoved;

			OperationLib::prepareOperations($this->eStructure, $inputAdded, 'update', $eCashflow);

			$eOperationRemoved = OperationLib::getByHash($hash)->find(fn($e) => $e['description'] === 'TEST ligne retirée', limit: 1);

			$this->assertEquals(1, OperationCashflow::model()->whereOperation($eOperationRemoved)->count(), $case.' : la ligne ajoutée est liée à l\'opération bancaire');

			$fw = new \FailWatch();

			OperationLib::prepareOperations($this->eStructure, $input, 'update', $fromCashflow ? $eCashflow : new \bank\Cashflow());

			if($refusal !== NULL) {
				$this->assertTrue($fw->has($refusal), $case.' : le retrait est refusé');
				continue;
			}

			$this->assertTrue($fw->ok(), $case.' : le retrait est accepté');

			$cOperationAfter = OperationLib::getByHash($hash);

			$this->assertEquals(FALSE, $cOperationAfter->offsetExists($eOperationRemoved['id']), $case.' : la ligne a disparu');
			$this->assertEquals(2, $cOperationAfter->count(), $case.' : il reste la ligne et sa contrepartie');
			$this->assertEquals(0, OperationCashflow::model()->whereOperation($eOperationRemoved)->count(), $case.' : son lien aussi');

			[, $eOperationBankAfter] = $this->splitAllocation($cOperationAfter);

			$this->assertEquals(round(abs(self::AMOUNT_ALLOCATION), 2), round((float)$eOperationBankAfter['amount'], 2), $case.' : la contrepartie est au montant du relevé');

		}

	}

	/**
	 * L'acompte se réécrit comme le reste, et l'exclusion qui l'en écartait ne protégeait de rien.
	 *
	 * manageDeposit() ajoute la TVA au montant de la ligne APRÈS son écriture et fait son propre
	 * update : le TTC se recalcule donc depuis le HT sans jamais s'accumuler. C'est vrai que la ligne
	 * soit réécrite ou recréée, l'ordre des opérations étant le même dans les deux cas.
	 */
	public function testDepositKeepsItsLineAndRecomputesTheTotal(): void {

		$eOperation = $this->createOperation(accountNumber: self::ACCOUNT_DEPOSIT, accountLabel: self::LABEL_DEPOSIT, vatValue: 20.00, vatRate: 20.0);

		$this->assertEquals(120.00, (float)OperationLib::getById($eOperation['id'])['amount'], 'la saisie stocke le TTC');

		// Le formulaire ne réaffiche pas le TTC stocké mais le HT : formatOperationForUpdate() retranche
		// le montant de l'écriture 4458 avant de remplir le champ. C'est ce HT qui est posté ici.
		$this->update($eOperation, ['description' => 'TEST acompte corrigé'], amount: 100.00, vatValue: 20.00, vatRate: 20.0);

		$eOperationAfter = OperationLib::getById($eOperation['id']);

		$this->assertEquals(TRUE, $eOperationAfter->exists(), 'la ligne garde son identifiant');
		$this->assertEquals('TEST acompte corrigé', $eOperationAfter['description'], 'et porte la correction');
		$this->assertEquals(120.00, (float)$eOperationAfter['amount'], 'le TTC est recalculé, pas accumulé');

	}

	/**
	 * Le défaut que l'exclusion masquait, et qui n'a rien à voir avec le chemin emprunté.
	 *
	 * La réconciliation entre le TTC stocké et le HT saisi vit dans la couche de présentation
	 * (OperationWrite.u.php, qui retranche l'écriture 4458 pour remplir le champ). Un appelant qui
	 * poste le montant lu en base — l'API, un script de reprise — le voit donc grossir de la TVA.
	 *
	 * Les deux chemins s'y trompent de la même façon, et c'est ce que ce test fixe : 120,00 devient
	 * 140,00 qu'on réécrive la ligne ou qu'on la recrée. Écarter les acomptes de la réécriture ne les
	 * protégeait pas, ça leur faisait seulement perdre leur identifiant en prime. Le jour où la
	 * conversion descendra dans le Lib, ce test devra dire 120,00 des deux côtés.
	 */
	public function testPostingTheTotalInflatesItOnBothPaths(): void {

		$eOperationInPlace = $this->createOperation(accountNumber: self::ACCOUNT_DEPOSIT, accountLabel: self::LABEL_DEPOSIT, vatValue: 20.00, vatRate: 20.0);

		$this->update($eOperationInPlace, ['description' => 'TEST TTC posté'], amount: 120.00, vatValue: 20.00, vatRate: 20.0);

		$this->assertEquals(140.00, (float)OperationLib::getById($eOperationInPlace['id'])['amount'], 'réécriture : le TTC posté est gonflé de la TVA');

		$eOperationRebuilt = $this->createOperation(accountNumber: self::ACCOUNT_DEPOSIT, accountLabel: self::LABEL_DEPOSIT, vatValue: 20.00, vatRate: 20.0);

		// Aucun identifiant posté : le groupe est reconstruit.
		$input = $this->buildInput($eOperationRebuilt, ['description' => 'TEST TTC posté'], amount: 120.00, vatValue: 20.00, vatRate: 20.0);
		$input['id'] = [];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');

		$eOperationAfter = $cOperation->find(fn($e) => \account\AccountLabelLib::isDeposit($e['accountLabel']))->first();

		$this->assertEquals(140.00, round((float)$eOperationAfter['amount'], 2), 'reconstruction : exactement le même montant');

	}

	/**
	 * La date de règlement survit à une modification.
	 *
	 * En modification, le formulaire montre cette date sans champ pour la saisir, donc rien ne la poste :
	 * prepareOperations() le reconstruisait donc à NULL à chaque enregistrement. Vide, il ne veut pas
	 * dire « inconnue » mais « pas encore réglée » (journal.yml), et c'est ce que le FEC transporte dans
	 * sa colonne DateRglt : une facture payée y devenait une facture en attente.
	 *
	 * Deux remèdes, testés ensemble ici : le formulaire poste désormais un doublon caché, comme il le
	 * fait déjà pour le mode de paiement, et le Lib n'écrase plus une clé que l'appelant n'a pas donnée.
	 */
	public function testPaymentDateSurvivesTheUpdate(): void {

		if($this->requireAllocationDecor(self::AMOUNT_ALLOCATION) === FALSE) {
			return;
		}

		$eCashflow = $this->createAllocatedCashflow(self::AMOUNT_ALLOCATION);
		$cOperationHash = OperationLib::getByHash($this->getAllocationHash($eCashflow));

		[$eOperationLine] = $this->splitAllocation($cOperationHash);

		$this->assertEquals(TRUE, $eOperationLine['paymentDate'] !== NULL, 'la ligne du décor porte une date de règlement');

		$paymentDate = $eOperationLine['paymentDate'];

		// Le POST du formulaire, sans la clé : c'est exactement ce qu'un champ désactivé produit.
		$input = $this->buildBankInput($eCashflow, $eOperationLine, 'TEST date de règlement');
		unset($input['paymentDate']);

		OperationLib::prepareOperations($this->eStructure, $input, 'update', $eCashflow);

		$this->assertEquals($paymentDate, OperationLib::getById($eOperationLine['id'])['paymentDate'], 'elle est toujours là');

	}

	/** La modification se journalise sous son propre événement, quel que soit le chemin. */
	public function testUpdateLogsAnUpdateEvent(): void {

		$eOperation = $this->createOperation();

		$this->update($eOperation, ['description' => 'TEST journalisation']);

		$eLog = \securing\Log::model()
			->select(['event'])
			->whereEvent('IN', [\securing\LogSetting::EVENT_OPERATION_CREATE, \securing\LogSetting::EVENT_OPERATION_UPDATE])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(\securing\LogSetting::EVENT_OPERATION_UPDATE, $eLog['event'], 'une modification reste une modification');

	}

	private function eFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure de référence #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	/**
	 * Le compte est pris au plan de la structure, jamais écrit en dur : askByClass() refuse un compte
	 * absent du plan, et le plan n'est pas le même d'une structure à l'autre.
	 */
	private function accountOrFail(string $class): \account\Account {

		$eAccount = \account\AccountLib::askByClass($class, $this->eFinancialYear());

		if($eAccount->empty()) {
			throw new \Exception('Compte '.$class.' absent du plan de la structure de référence #'.static::STRUCTURE);
		}

		return $eAccount;

	}

	/**
	 * Une écriture posée par le chemin du formulaire, et non par createFromValues() : c'est lui qui
	 * dérive l'écriture de TVA, et un test qui la poserait à la main ne prouverait rien de sa
	 * recréation.
	 */
	private function createOperation(
		string $accountNumber = self::ACCOUNT_VAT,
		string $accountLabel = self::LABEL_VAT,
		float $vatValue = 0.0,
		float $vatRate = 0.0
	): Operation {

		$eFinancialYear = $this->eFinancialYear();
		$this->accountOrFail($accountNumber);

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => $accountNumber],
			'accountLabel' => [0 => $accountLabel],
			'description' => [0 => 'TEST écriture d\'origine'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 100.00],
			'vatRate' => [0 => $vatRate],
			'vatValue' => [0 => $vatValue],
		]);

		if($cOperation->empty()) {
			throw new \Exception('La saisie de référence a échoué');
		}

		return OperationLib::getById($cOperation->first()['id']);

	}

	private function getVatOperation(Operation $eOperation): Operation {

		return Operation::model()
			->select(Operation::getSelection())
			->whereOperation($eOperation)
			->sort(['id' => SORT_DESC])
			->get();

	}

	private function countVatOperations(Operation $eOperation): int {

		return Operation::model()
			->whereOperation($eOperation)
			->count();

	}

	private function attach(Operation $eOperation, \asset\Asset $eAsset, string $mode): void {

		$amount = (float)$eOperation['amount'];

		// insert() prend son argument par référence : un new passé directement rend une notice.
		$eOperationAsset = new OperationAsset([
			'operation' => $eOperation,
			'asset' => $eAsset,
			'amount' => $amount,
			'mode' => $mode,
		]);

		OperationAsset::model()->insert($eOperationAsset);

	}

	/**
	 * La table n'a pas de clé propre, son identité est le couple (operation, asset) : c'est le compte
	 * des lignes qui dit si le lien est là, exists() ne s'y applique pas.
	 */
	private function getLinks(\asset\Asset $eAsset): \Collection {

		return OperationAsset::model()
			->select(OperationAsset::getSelection())
			->whereAsset($eAsset)
			->getCollection();

	}

	private function createAsset(): \asset\Asset {

		$startDate = $this->eFinancialYear()['startDate'];

		$eAsset = new \asset\Asset([
			'accountNumber' => self::ACCOUNT_ASSET,
			'accountLabel' => self::LABEL_ASSET,
			'value' => 100.00,
			'residualValue' => 0.0,
			'description' => 'TEST immobilisation '.uniqid(),
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 48,
			'economicAmortization' => 0.0,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 48,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 48 month - 1 day')),
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\asset\Asset::model()->insert($eAsset);

		return $eAsset;

	}

	/** Le POST du formulaire de modification, tel que getUpdateGrid le produit. */
	private function buildInput(
		Operation $eOperation,
		array $values,
		?float $amount = NULL,
		?string $accountLabel = NULL,
		?string $accountNumber = NULL,
		float $vatValue = 0.0,
		?string $asset = NULL,
		float $vatRate = 0.0
	): array {

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

		$input = [
			'hash' => $eOperation['hash'],
			'financialYear' => $eOperation['financialYear']['id'],
			'id' => [0 => $eOperation['id']],
			'date' => [0 => $eOperation['date']],
			'accountNumber' => [0 => $accountNumber ?? $eOperation['accountNumber']],
			'accountLabel' => [0 => $accountLabel ?? $eOperation['accountLabel']],
			'description' => [0 => $values['description'] ?? $eOperation['description']],
			'document' => [0 => $values['document'] ?? ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => $eOperation['type']],
			'amount' => [0 => $amount ?? (float)$eOperation['amount']],
			'vatRate' => [0 => $vatRate],
			'vatValue' => [0 => $vatValue],
		];

		// Le formulaire ne poste la clé que pour les lignes qui portent le champ.
		if($asset !== NULL) {
			$input['asset'] = [0 => $asset];
		}

		return $input;

	}

	/**
	 * Le POST du formulaire d'allocation bancaire. Il poste l'identifiant de la ligne mais tait la
	 * contrepartie de banque, que formatOperationForUpdate() écarte de l'affichage : c'est exactement
	 * la situation que le critère de désignation doit savoir lire.
	 */
	private function buildBankInput(\bank\Cashflow $eCashflow, Operation $eOperationLine, string $description): array {

		$_POST = [
			'journalCode' => $eOperationLine['journalCode']['id'],
			'paymentMethod' => $this->getMethod()['id'],
		];

		return [
			'hash' => $eOperationLine['hash'],
			'financialYear' => $eOperationLine['financialYear']['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'paymentDate' => $eOperationLine['paymentDate'] ?? $eOperationLine['date'],
			'id' => [0 => $eOperationLine['id']],
			'date' => [0 => $eOperationLine['date']],
			'accountNumber' => [0 => $eOperationLine['accountNumber']],
			'accountLabel' => [0 => $eOperationLine['accountLabel']],
			'description' => [0 => $description],
			'document' => [0 => $eOperationLine['document'] ?? ''],
			'thirdParty' => [0 => $eOperationLine['thirdParty']['id'] ?? ''],
			'type' => [0 => $eOperationLine['type']],
			'amount' => [0 => (float)$eOperationLine['amount']],
			'vatRate' => [0 => (string)($eOperationLine['vatRate'] ?? 0)],
			'vatRule' => [0 => $eOperationLine['vatRule'] ?? ''],
			'vatValue' => [0 => '0'],
		];

	}

	private function update(
		Operation $eOperation,
		array $values,
		?float $amount = NULL,
		?string $accountLabel = NULL,
		?string $accountNumber = NULL,
		float $vatValue = 0.0,
		?string $asset = NULL,
		float $vatRate = 0.0
	): \Collection {

		return OperationLib::prepareOperations(
			\structure\Structure::getConnected(),
			$this->buildInput($eOperation, $values, $amount, $accountLabel, $accountNumber, $vatValue, $asset, $vatRate),
			'update'
		);

	}

}
?>
