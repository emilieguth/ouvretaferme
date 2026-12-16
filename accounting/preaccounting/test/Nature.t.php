<?php
namespace preaccounting;

/**
 * La proposition par nature sur les lignes de facture reçues, telle que l'écran des achats de la bêta la
 * lit : d'où vient la nature, ce qu'elle donne comme compte, et l'état qu'elle donne au rang.
 *
 * Les factures sont posées en mémoire : NatureLib::getProposals() ne lit que les factures qu'on lui
 * passe. Le décor F1 est hors de la bêta des natures, ce que `testOutsideBeta`
 * éprouve sur la liste de l'écran ; la liste en bêta est dans `NatureScreen`.
 *
 * Lancement : dev/test package=preaccounting file=Nature
 */
class NatureTest extends NatureFixtureTest {

	/**
	 * R32, R37 : la nature tranchée par l'équipe passe avant celle du parc, même formée après elle, et
	 * avant les modèles. R15 : une structure qui a retenu sa propre nature la garde.
	 */
	public function testDecidedOrder(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Ramette papier', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU, shared: \company\NatureLib::TELECOM_INTERNET, decided: \company\NatureLib::FOURNITURES_BUREAU);
		$eItemLocal = $this->createItem($siren, 'Classeur', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU, decided: \company\NatureLib::FOURNITURES_BUREAU);

		$this->retain($eItemLocal, $this->eStructure, \company\NatureLib::TELECOM_INTERNET);

		[$decided, $local] = array_values($this->getProposals($this->createInvoicing($siren, [
			['Ramette papier', 12.0],
			['Classeur', 4.0],
		])));

		$this->assertEquals(\company\NatureLib::DECIDED, $decided['natureOrigin'], 'la nature tranchée passe avant le parc et les modèles');
		$this->assertEquals(\company\NatureLib::FOURNITURES_BUREAU, $decided['nature']);
		$this->assertEquals('', $decided['accountNumber'], 'l\'équipe n\'écrit aucun compte d\'office');
		$this->assertEquals(['6064'], $decided['accountNumbers'], 'le compte de la nature tranchée se clique');
		$this->assertEquals([], $decided['natures'], 'le désaccord des modèles ne se montre plus');
		$this->assertEquals(\company\NatureLib::LOCAL, $local['natureOrigin'], 'la nature retenue par la structure passe avant la décision de l\'équipe');
		$this->assertEquals(\company\NatureLib::TELECOM_INTERNET, $local['nature']);
		$this->assertEquals([\company\NatureLib::FOURNITURES_BUREAU], $local['proposed'], 'la nature tranchée est celle vers laquelle la structure revient');

	}

	/** CL-26 : le choix d'une structure ne se voit jamais d'une autre. */
	public function testOtherStructureNeverSeen(): void {

		$siren = $this->getSiren();

		$eItem = $this->createItem($siren, 'Classeur', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		$this->retain($eItem, new \structure\Structure(['id' => $this->eStructure['id'] + 1]), \company\NatureLib::FOURNITURES_BUREAU);

		$proposal = first($this->getProposals($this->createInvoicing($siren, [['Classeur', 4.0]])));

		$this->assertEquals(\company\NatureLib::DECIDED, $proposal['natureOrigin']);
		$this->assertEquals(\company\NatureLib::TELECOM_INTERNET, $proposal['nature']);

	}

	/**
	 * R24 : deux modèles en désaccord mettent à cliquer les comptes de leurs deux natures, aucun d'office,
	 * même quand un seul leur est commun, et au-delà de trois la ligne n'a plus que son champ.
	 */
	public function testDisagreement(): void {

		$siren = $this->getSiren();

		$eDictionaryItemPruner = $this->createItem($siren, 'Sécateur', \company\NatureLib::FOURNITURES_CULTURE, \company\NatureLib::PETIT_OUTILLAGE);
		$eDictionaryItemPaper = $this->createItem($siren, 'Ramette papier', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU);
		$eDictionaryItemSeeds = $this->createItem($siren, 'Graines de courges', \company\NatureLib::ALIMENTS_ANIMAUX, \company\NatureLib::PRODUITS_PRODUCTEURS);

		$arbitrated = [
			$eDictionaryItemPruner['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::FOURNITURES_CULTURE, \company\NatureLib::PETIT_OUTILLAGE]],
			$eDictionaryItemPaper['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU]],
			$eDictionaryItemSeeds['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::ALIMENTS_ANIMAUX, \company\NatureLib::PRODUITS_PRODUCTEURS]],
		];

		$this->arbitrate($arbitrated);

		$eLine = $this->getRow($siren, 'Sécateur', 18.0);

		$this->assertEquals('', $eLine['proposal']['accountNumber'], 'les deux natures donnent le même compte, il ne s\'écrit pas d\'office');
		$this->assertEquals(['6063'], $eLine['proposal']['accountNumbers'], 'il se clique');
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));

		$eLine = $this->getRow($siren, 'Ramette papier', 12.0);

		$this->assertEquals([\company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU], $eLine['proposal']['natures']);
		$this->assertEquals('', $eLine['proposal']['accountNumber'], 'aucun compte d\'office');
		$this->assertEquals(['626', '6064'], $eLine['proposal']['accountNumbers'], 'les comptes des deux natures se cliquent');
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));

		$eLine = $this->getRow($siren, 'Graines de courges', 42.0, self::OPENED + ['60114' => TRUE]);

		$this->assertEquals([], $eLine['proposal']['accountNumbers'], 'quatre comptes, la ligne n\'a plus que son champ');
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));

		$eLine = $this->getRow($siren, 'Graines de courges', 42.0);

		$this->assertEquals(['607', '60228', '60225'], $eLine['proposal']['accountNumbers'], 'un compte fermé ne compte pas parmi les trois');

		$eDictionaryItemTiller = $this->createItem($siren, 'Motobineuse', \company\NatureLib::MATERIEL_MACHINES, \company\NatureLib::PETIT_OUTILLAGE);

		$this->arbitrate($arbitrated + [
			$eDictionaryItemTiller['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::MATERIEL_MACHINES, \company\NatureLib::PETIT_OUTILLAGE]],
		]);

		$eLine = $this->getRow($siren, 'Motobineuse', 800.0, self::OPENED + ['2154' => TRUE, '2155' => TRUE]);

		$this->assertEquals('', $eLine['proposal']['accountNumber'], 'au-delà du seuil, aucun compte d\'office, même partagé par les deux natures');
		$this->assertEquals(['2154', '6063', '2155'], $eLine['proposal']['accountNumbers'], 'les immobilisations des deux natures et la charge se cliquent');
		$this->assertTrue($eLine['proposal']['asset']);
		$this->assertTrue($eLine['proposal']['split']);
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));

	}

	/**
	 * CL-25 : sans nature du parc, à égalité entre les structures, l'article retourne aux modèles. Ce que
	 * les autres structures ont retenu n'entre jamais dans la proposition d'une autre.
	 */
	public function testTieReturnsToModels(): void {

		$siren = $this->getSiren();

		$eItem = $this->createItem($siren, 'Classeur', \company\NatureLib::FOURNITURES_BUREAU, \company\NatureLib::FOURNITURES_BUREAU);

		$this->arbitrate([$eItem['id'] => ['nature' => \company\NatureLib::FOURNITURES_BUREAU, 'natures' => []]]);

		foreach(range(1, 10) as $position) {
			$this->retain($eItem, new \structure\Structure(['id' => $this->eStructure['id'] + $position]), ($position % 2) ? \company\NatureLib::TELECOM_INTERNET : \company\NatureLib::PETIT_OUTILLAGE);
		}

		$proposal = first($this->getProposals($this->createInvoicing($siren, [['Classeur', 4.0]])));

		$this->assertEquals(\company\NatureLib::MODELS, $proposal['natureOrigin']);
		$this->assertEquals(\company\NatureLib::FOURNITURES_BUREAU, $proposal['nature']);

	}

	/**
	 * Au-delà du seuil, l'immobilisation et la charge se cliquent, aucune d'office : la ligne n'entre pas
	 * dans « Accepter les N ».
	 */
	public function testAboveThresholdNotAcceptable(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Récolteuse à mesclun', NULL, NULL, decided: \company\NatureLib::MOBILIER);
		$eDictionaryItemFiber = $this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		// Seul un compte écrit d'office s'accepte : la nature de l'abonnement est celle de la structure
		$this->retain($eDictionaryItemFiber, $this->eStructure, \company\NatureLib::TELECOM_INTERNET);

		$eLineAsset = $this->getRow($siren, 'Récolteuse à mesclun', 705.75);
		$eLineProposed = $this->getRow($siren, 'Abonnement fibre', 30.0);

		$this->assertEquals('', $eLineAsset['proposal']['accountNumber']);
		$this->assertEquals(['2184', '6063'], $eLineAsset['proposal']['accountNumbers'], 'l\'immobilisation et la charge');
		$this->assertTrue($eLineAsset['proposal']['asset']);
		$this->assertTrue($eLineAsset['proposal']['split'], 'le choix porte sur la ligne');
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLineAsset));

		$cLine = new \Collection([1 => $eLineAsset, 2 => $eLineProposed]);
		PurchaseLib::applyShares($cLine);

		$this->assertEquals([2], array_keys(PurchaseLib::getAcceptable($cLine)->getArrayCopy()));

	}

	/**
	 * R9 : le café et les collations ne présument pas pour qui ils sont achetés. Aucun compte d'office, les
	 * deux se cliquent, et la ligne n'entre pas dans « Accepter les N ».
	 */
	public function testNoDefaultAllClickable(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Café grain 1 kg', NULL, NULL, decided: \company\NatureLib::REPAS_BOISSONS);

		$eLine = $this->getRow($siren, 'Café grain 1 kg', 24.0, self::OPENED + ['6257' => TRUE]);

		$this->assertEquals('', $eLine['proposal']['accountNumber']);
		$this->assertEquals(['60225', '6257'], $eLine['proposal']['accountNumbers']);
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));
		$cLine = new \Collection([1 => $eLine]);
		PurchaseLib::applyShares($cLine);

		$this->assertEquals(0, PurchaseLib::getAcceptable($cLine)->count(), '« Accepter les N » ne la touche pas');

	}

	/**
	 * Une nature retenue par la structure propose son compte par défaut, et met les autres à côté. Sous les
	 * modèles, le compte par défaut passe en tête des comptes à cliquer (Q2). Un compte fermé ne se clique
	 * pas.
	 */
	public function testDefaultWithOthers(): void {

		$siren = $this->getSiren();

		$eDictionaryItemGarlic = $this->createItem($siren, 'Ail vrac AB', NULL, NULL, decided: \company\NatureLib::PRODUITS_PRODUCTEURS);
		$this->createItem($siren, 'Agneau', NULL, NULL, decided: \company\NatureLib::ANIMAUX);

		$eLine = $this->getRow($siren, 'Ail vrac AB', 28.0);

		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));
		$this->assertEquals('', $eLine['proposal']['accountNumber']);
		$this->assertEquals(['607', '60228', '60225'], $eLine['proposal']['accountNumbers'], 'le compte par défaut en tête des comptes à cliquer');

		$opened = self::OPENED;
		unset($opened['60228']);

		$this->assertEquals(['607', '60225'], $this->getRow($siren, 'Ail vrac AB', 28.0, $opened)['proposal']['accountNumbers'], 'un compte fermé ne se clique pas');

		$eLine = $this->getRow($siren, 'Agneau', 180.0, self::OPENED + ['60117' => TRUE]);

		$this->assertEquals('', $eLine['proposal']['accountNumber']);
		$this->assertEquals(['60117', '607'], $eLine['proposal']['accountNumbers'], 'un animal acheté va d\'abord aux achats d\'animaux');

		$this->retain($eDictionaryItemGarlic, $this->eStructure, \company\NatureLib::PRODUITS_PRODUCTEURS);

		$eLine = $this->getRow($siren, 'Ail vrac AB', 28.0);

		$this->assertEquals(PurchaseLib::PROPOSED, PurchaseLib::getState($eLine), 'la nature retenue par la structure écrit son compte d\'office');
		$this->assertEquals('607', $eLine['proposal']['accountNumber']);
		$this->assertEquals(['60228', '60225'], $eLine['proposal']['accountNumbers']);

	}

	/**
	 * Un achat personnel passe au compte de l'exploitant individuel, ne propose rien à une société, et le
	 * laisse à cliquer quand la forme juridique est inconnue.
	 */
	public function testPersonalPurchaseByLegalCategory(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Courses perso', NULL, NULL, decided: \company\NatureLib::ACHAT_PERSONNEL);

		$eInvoicing = $this->createInvoicing($siren, [['Courses perso', 45.0]]);
		$opened = self::OPENED + ['108' => TRUE];

		$proposal = first($this->getProposals($eInvoicing, $opened, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL));

		$this->assertEquals('', $proposal['accountNumber'], 'exploitant individuel, sous la nature tranchée par l\'équipe');
		$this->assertEquals(['108'], $proposal['accountNumbers'], 'exploitant individuel');

		$proposal = first($this->getProposals($eInvoicing, $opened, \structure\StructureSetting::CATEGORIE_GAEC));

		$this->assertEquals('', $proposal['accountNumber'], 'une société');
		$this->assertEquals([], $proposal['accountNumbers']);

		$proposal = first($this->getProposals($eInvoicing, $opened));

		$this->assertEquals('', $proposal['accountNumber'], 'forme inconnue');
		$this->assertEquals(['108'], $proposal['accountNumbers']);

	}

	/**
	 * R18 : le compte que la structure a choisi pour une nature passe avant la table, s'il est ouvert, et
	 * s'écrit d'office même quand seuls les modèles ont donné la nature à l'article.
	 */
	public function testNatureAccount(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Abonnement fibre', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::TELECOM_INTERNET);

		$this->arbitrate([$eDictionaryItem['id'] => ['nature' => \company\NatureLib::TELECOM_INTERNET, 'natures' => []]]);

		\company\NatureAccountLib::synchronizeAccount($this->eStructure, \company\NatureLib::TELECOM_INTERNET, '6064');

		$eLine = $this->getRow($siren, 'Abonnement fibre', 30.0);

		$this->assertEquals(\company\NatureLib::MODELS, $eLine['proposal']['natureOrigin'], 'contrôle du contrôle : la nature vient des modèles');
		$this->assertEquals('6064', $eLine['proposal']['accountNumber'], 'le compte de la structure s\'écrit d\'office');
		$this->assertEquals(['626'], $eLine['proposal']['accountNumbers'], 'celui de la table passe à côté');
		$this->assertEquals(PurchaseLib::PROPOSED, PurchaseLib::getState($eLine));

		$eLine = $this->getRow($siren, 'Abonnement fibre', 30.0, ['626' => TRUE]);

		$this->assertEquals('', $eLine['proposal']['accountNumber'], 'un compte fermé ne se propose pas, et la table ne le remplace pas');
		$this->assertEquals(['626'], $eLine['proposal']['accountNumbers'], 'le compte de la table reste à cliquer');
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));

	}

	/** Trois meubles qui ne passent le seuil qu'ensemble forment un groupe sur leur facture. */
	public function testSet(): void {

		$siren = $this->getSiren();

		foreach(['Étagère Atlas', 'Étagère Spaceo', 'Meuble sous évier'] as $name) {
			$this->createItem($siren, $name, NULL, NULL, decided: \company\NatureLib::MOBILIER);
		}

		$eInvoicing = $this->createInvoicing($siren, [
			['Étagère Atlas', 189.0],
			['Étagère Spaceo', 219.0],
			['Meuble sous évier', 149.0],
		]);

		$proposals = $this->getProposals($eInvoicing);

		foreach($proposals as $proposal) {
			$this->assertEquals($eInvoicing['id'].'|'.\company\NatureLib::MOBILIER, $proposal['set']);
			$this->assertEquals(['2184', '6063'], $proposal['accountNumbers'], 'le groupe passe le seuil');
			$this->assertEquals('', $proposal['alone']['accountNumber'], 'sortie du groupe, la ligne n\'a rien d\'office sous la nature tranchée par l\'équipe');
			$this->assertEquals(['6063'], $proposal['alone']['accountNumbers'], 'seule, la ligne reste une charge');
		}

		$cLine = new \Collection();

		foreach($eInvoicing['cLine'] as $eLine) {
			$cLine[$eLine['id']] = $this->getRowOf($eLine, $eInvoicing, $proposals);
		}

		$blocks = PurchaseLib::getBlocks($cLine);

		$this->assertEquals(1, count($blocks['decide']), 'les trois lignes sous une seule tête');
		$this->assertEquals(3, $blocks['decideCount']);
		$this->assertEquals(3, $blocks['decide'][0]['set']['number']);
		$this->assertEquals(557.0, $blocks['decide'][0]['set']['amount']);

		// Une ligne déjà réglée reste dans le total qui fonde la question : la tête dit le même total
		$eLineSettled = $cLine->first();
		$eLineSettled['accountNumber'] = '6063';

		$blocks = PurchaseLib::getBlocks($cLine);

		$this->assertEquals(2, $blocks['decide'][0]['set']['number']);
		$this->assertEquals(557.0, $blocks['decide'][0]['set']['amount'], 'le total de la tête est celui de la décision');

	}

	/**
	 * Les rangs d'une même facture se suivent sans répéter le fournisseur ni la pièce, d'une place à
	 * l'autre : seule la tête d'un groupe interrompt la suite, puisqu'elle s'intercale entre deux rangs.
	 */
	public function testFollowupAcrossPlaces(): void {

		$siren = $this->getSiren();

		foreach(['Étagère Atlas', 'Étagère Spaceo', 'Meuble sous évier'] as $name) {
			$this->createItem($siren, $name, NULL, NULL, decided: \company\NatureLib::MOBILIER);
		}

		$eInvoicing = $this->createInvoicing($siren, [
			['Article jamais vu', 12.0],
			['Autre article jamais vu', 15.0],
			['Étagère Atlas', 189.0],
			['Étagère Spaceo', 219.0],
			['Meuble sous évier', 149.0],
		]);

		$proposals = $this->getProposals($eInvoicing);

		$cLine = new \Collection();

		foreach($eInvoicing['cLine'] as $eLine) {
			$cLine[$eLine['id']] = $this->getRowOf($eLine, $eInvoicing, $proposals);
		}

		$blocks = PurchaseLib::getBlocks($cLine);

		$this->assertEquals(3, count($blocks['decide']), 'contrôle du contrôle : deux rangs seuls, puis un groupe');

		$followups = [];

		foreach($blocks['decide'] as ['cLine' => $cLinePlace]) {
			foreach($cLinePlace as $eLine) {
				$followups[] = $eLine['followup'];
			}
		}

		$this->assertEquals([FALSE, TRUE, FALSE, TRUE, TRUE], $followups);

	}

	/** Deux lignes du même article sur une facture, sous la question du seuil, font deux rangs. */
	public function testSplitBySameItem(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Tondeuse', NULL, NULL, decided: \company\NatureLib::MOBILIER);

		$eInvoicing = $this->createInvoicing($siren, [
			['Tondeuse', 600.0],
			['Tondeuse', 650.0],
		]);

		$proposals = $this->getProposals($eInvoicing);

		$this->assertEquals(2, count($proposals));

		foreach($proposals as $proposal) {
			$this->assertTrue($proposal['split'], 'chaque ligne pose sa propre question de durée');
		}

	}

	/**
	 * Une livraison sur la facture d'un bien fait un rang à elle (Q2 A) : sa part dans la valeur du bien est
	 * propre à sa facture. Un bien encore à choisir suffit, et un compte d'immobilisation déjà posé aussi,
	 * comme des matériaux classés par l'équipe, dont les immobilisations se cliquent. Sans bien, la
	 * livraison se fond avec celles des autres factures du fournisseur, comme avant, et des travaux qui
	 * peuvent devenir un bien ne sont pas leur propre frais.
	 */
	public function testAssetCostSplit(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Récolteuse à mesclun', NULL, NULL, decided: \company\NatureLib::MOBILIER);
		$this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);
		$this->createItem($siren, 'Livraison', NULL, NULL, decided: \company\NatureLib::FRAIS_PORT);

		$opened = self::OPENED + ['6241' => TRUE];

		$eInvoicingAsset = $this->createInvoicing($siren, [['Récolteuse à mesclun', 705.75], ['Livraison', 35.0]]);
		$proposals = $this->getProposals($eInvoicingAsset, $opened);
		[$lineAsset, $lineFee] = $eInvoicingAsset['cLine']->getIds();

		$this->assertTrue($proposals[$lineAsset]['asset'], 'contrôle du contrôle : la récolteuse peut devenir un bien');
		$this->assertEquals('', $proposals[$lineFee]['accountNumber'], 'sous la nature tranchée par l\'équipe, la livraison n\'a rien d\'office');
		$this->assertEquals(['6241'], $proposals[$lineFee]['accountNumbers'], 'sa charge se clique');
		$this->assertTrue($proposals[$lineFee]['split'], 'à côté d\'un bien possible, la livraison fait un rang à elle');

		$eInvoicingPosted = $this->createInvoicing($siren, [['Tondeuse autoportée', 2400.0], ['Livraison', 35.0]]);
		[$linePosted, $lineFeePosted] = $eInvoicingPosted['cLine']->getIds();
		$eInvoicingPosted['cLine'][$linePosted]['accountNumber'] = '2154';

		$this->assertTrue($this->getProposals($eInvoicingPosted, $opened)[$lineFeePosted]['split'], 'à côté d\'un compte d\'immobilisation posé aussi');

		$eInvoicingCharge = $this->createInvoicing($siren, [['Abonnement fibre', 30.0], ['Livraison', 35.0]]);
		[, $lineFeeCharge] = $eInvoicingCharge['cLine']->getIds();

		$this->assertFalse($this->getProposals($eInvoicingCharge, $opened)[$lineFeeCharge]['split'], 'sans bien, la livraison se fond avec les autres');

		$this->createItem($siren, 'Parpaings', NULL, NULL, decided: \company\NatureLib::MATERIAUX_CONSTRUCTION);
		$this->createItem($siren, 'Pose bardage', NULL, NULL, decided: \company\NatureLib::TRAVAUX_ENTREPRISE);

		$openedBuilding = $opened + ['6152' => TRUE, '2131' => TRUE];

		$eInvoicingMaterials = $this->createInvoicing($siren, [['Parpaings', 120.0], ['Livraison', 35.0]]);
		$proposals = $this->getProposals($eInvoicingMaterials, $openedBuilding);
		[$lineMaterials, $lineFeeMaterials] = $eInvoicingMaterials['cLine']->getIds();

		$this->assertTrue($proposals[$lineMaterials]['asset'], 'contrôle du contrôle : sous la nature tranchée par l\'équipe, les matériaux peuvent devenir un bien');
		$this->assertTrue($proposals[$lineFeeMaterials]['split'], 'à côté de matériaux qui peuvent devenir un bien, la livraison fait un rang à elle');

		$this->createItem($siren, 'Remorque plateau', NULL, NULL, decided: \company\NatureLib::VEHICULES);

		$eInvoicingVehicle = $this->createInvoicing($siren, [['Remorque plateau', 620.0], ['Livraison', 35.0]]);
		$proposals = $this->getProposals($eInvoicingVehicle, $opened + ['2182' => TRUE]);
		[$lineVehicle, $lineFeeVehicle] = $eInvoicingVehicle['cLine']->getIds();

		$this->assertEquals(['2182'], $proposals[$lineVehicle]['accountNumbers'], 'contrôle du contrôle : sous la nature tranchée par l\'équipe, la remorque n\'a que son immobilisation à cliquer');
		$this->assertFalse($proposals[$lineVehicle]['asset'], 'aucune charge à lui opposer, la question « Charge ou immobilisation ? » ne se pose pas');
		$this->assertTrue($proposals[$lineFeeVehicle]['split'], 'à côté d\'une remorque qui peut devenir un bien, la livraison fait un rang à elle');

		$eInvoicingWorks = $this->createInvoicing($siren, [['Pose bardage', 400.0]]);
		$eInvoicingWorksOther = $this->createInvoicing($siren, [['Pose bardage', 650.0]]);

		foreach([$eInvoicingWorks, $eInvoicingWorksOther] as $eInvoicingWork) {

			$proposal = first($this->getProposals($eInvoicingWork, $openedBuilding));

			$this->assertTrue($proposal['asset'], 'contrôle du contrôle : les travaux peuvent devenir un bien');
			$this->assertFalse($proposal['split'], 'les travaux ne sont pas leur propre frais, l\'article reste un seul rang');

		}

	}

	/**
	 * Au-delà du seuil, une nature qui s'immobilise ne prend pas le compte de charge que la structure lui a
	 * choisi (R18), même sous la nature tranchée par l'équipe.
	 */
	public function testNatureAccountAboveThreshold(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Récolteuse à mesclun', NULL, NULL, decided: \company\NatureLib::MOBILIER);

		\company\NatureAccountLib::synchronizeAccount($this->eStructure, \company\NatureLib::MOBILIER, '6063');

		$this->assertEquals('6063', $this->getRow($siren, 'Récolteuse à mesclun', 120.0)['proposal']['accountNumber'], 'contrôle du contrôle : sous le seuil, le compte de la structure s\'écrit');

		$eLine = $this->getRow($siren, 'Récolteuse à mesclun', 705.75);

		$this->assertEquals('', $eLine['proposal']['accountNumber'], 'au-delà du seuil, rien d\'office');
		$this->assertEquals(['2184', '6063'], $eLine['proposal']['accountNumbers']);
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));

	}

	/** Q3 : un désaccord des modèles n'a rien d'office, même quand la structure a choisi le compte d'une des deux natures. */
	public function testDisagreementIgnoresNatureAccount(): void {

		$siren = $this->getSiren();

		$eDictionaryItem = $this->createItem($siren, 'Ramette papier', \company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU);

		$this->arbitrate([$eDictionaryItem['id'] => ['nature' => NULL, 'natures' => [\company\NatureLib::TELECOM_INTERNET, \company\NatureLib::FOURNITURES_BUREAU]]]);

		\company\NatureAccountLib::synchronizeAccount($this->eStructure, \company\NatureLib::TELECOM_INTERNET, '6064');

		$eLine = $this->getRow($siren, 'Ramette papier', 12.0);

		$this->assertEquals('', $eLine['proposal']['accountNumber']);
		$this->assertEquals(['626', '6064'], $eLine['proposal']['accountNumbers'], 'les comptes des deux natures se cliquent');
		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($eLine));

	}

	/**
	 * Hors de la bêta, l'écran des achats reste celui d'aujourd'hui : aucun rang ne porte de proposition,
	 * même pour un article que le dictionnaire connaît. Lu sur ResumeLib::getMissingAccounts(), la liste
	 * que l'écran affiche, et non sur un rang écrit à la main.
	 */
	public function testOutsideBeta(): void {

		$this->assertFalse(\company\CompanySetting::isNatureActive($this->eStructure), 'le décor est hors de la bêta');

		$siren = $this->getSiren();

		$this->createItem($siren, 'Abonnement fibre', NULL, NULL, decided: \company\NatureLib::TELECOM_INTERNET);

		$eInvoicing = $this->createInvoicingReceived($siren, [['Abonnement fibre', 30.0]]);

		$cLineMissing = $this->getMissingRows($eInvoicing);

		$this->assertEquals(1, $cLineMissing->count(), 'contrôle du contrôle : la ligne reçue a son rang à l\'écran');
		$this->assertTrue($this->getProposals($eInvoicing) !== [], 'contrôle du contrôle : en bêta, l\'article aurait sa proposition');

		foreach($cLineMissing as $eLineMissing) {
			$this->assertEquals(NULL, $eLineMissing['proposal'], 'aucun rang ne porte de proposition');
			$this->assertFalse($eLineMissing['hasRule'], 'ni de règle');
		}

		$this->assertEquals(PurchaseLib::TO_CHOOSE, PurchaseLib::getState($cLineMissing->first()), 'le compte se choisit, comme avant la bêta');

	}

	/**
	 * Une ligne de groupe (BT-X-8) reprend la somme de ses lignes de détail (règle BR-FREXT-CO-13) : elle n'est pas un
	 * article, et ne reçoit aucune proposition, même quand son libellé en a une au dictionnaire.
	 */
	public function testGroupLineHasNoProposal(): void {

		$siren = $this->getSiren();

		$this->createItem($siren, 'Fournitures', NULL, NULL, decided: \company\NatureLib::FOURNITURES_BUREAU);
		$this->createItem($siren, 'Classeur', NULL, NULL, decided: \company\NatureLib::FOURNITURES_BUREAU);

		$eInvoicing = $this->createInvoicing($siren, [['Fournitures', 4.0], ['Classeur', 4.0]]);

		[$lineGroup, $lineDetail] = $eInvoicing['cLine']->getIds();

		$eInvoicing['cLine'][$lineGroup]['subtype'] = \invoicing\Line::GROUP;
		$eInvoicing['cLine'][$lineDetail]['subtype'] = \invoicing\Line::DETAIL;

		$this->assertEquals([$lineDetail], array_keys($this->getProposals($eInvoicing)), 'seule la ligne de détail a sa proposition');

		// Une ligne de groupe classée en immobilisation n'est pas un bien : la livraison voisine se fond avec les autres
		$this->createItem($siren, 'Livraison', NULL, NULL, decided: \company\NatureLib::FRAIS_PORT);

		$eInvoicingAsset = $this->createInvoicing($siren, [['Matériel', 2400.0], ['Livraison', 35.0]]);
		[$lineGroupAsset, $lineFee] = $eInvoicingAsset['cLine']->getIds();
		$eInvoicingAsset['cLine'][$lineGroupAsset]['subtype'] = \invoicing\Line::GROUP;
		$eInvoicingAsset['cLine'][$lineGroupAsset]['accountNumber'] = '2154';

		$this->assertFalse($this->getProposals($eInvoicingAsset, self::OPENED + ['6241' => TRUE])[$lineFee]['split'], 'à côté d\'une ligne de groupe en immobilisation, la livraison ne fait pas un rang à elle');

	}

}
?>
