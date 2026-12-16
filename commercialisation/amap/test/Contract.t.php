<?php
namespace amap;

require_once __DIR__.'/../../shop/test/ShareFixture.php';

/**
 * Le contrat qu'une structure ouvre sur une AMAP : son état, les distributions qu'il couvre, ce que
 * la publication refuse et ce qu'elle ouvre dans la boutique du collectif.
 *
 * Ce qui s'y prouve :
 * 1. l'état courant se **dérive** de la période et n'écrit rien : `getStage()` rend `STAGE_OPEN`,
 *    `STAGE_RUNNING` ou `STAGE_FINISHED` sur un contrat `OPEN`, rend `status` tel quel sur un
 *    brouillon et sur un archivé, et la colonne relue en base n'a pas bougé ;
 * 2. le jeu des distributions se dérive lui aussi, et il exclut quatre cas qu'un `whereProducer()`
 *    seul laisserait entrer : hors de la période, tenue par un autre producteur, annulée, et d'un
 *    autre collectif ;
 * 3. CL-05 : publier un contrat qui ne couvre aucune distribution tenue est refusé par la chaîne
 *    d'erreur, et le contrat reste brouillon **en base** ;
 * 4. la publication pose le rayon **une fois** par catalogue et garnit les dates **à chaque fois** :
 *    un second contrat du même producteur sur le même catalogue n'ajoute pas de rayon, et met
 *    pourtant ses propres dates en vente ;
 * 5. la participation à la boutique du collectif suit le rattachement : posée par `create()`,
 *    retirée par `archive()`, reposée par `restore()`, et `restore()` sur un producteur déjà
 *    participant n'en laisse qu'une, relue **en base** par une seconde requête ;
 * 6. un champ de ligne posté imbriqué d'un cran de plus (`number[0][0]`) est refusé sur **chacune**
 *    des trois colonnes, sans avertissement PHP et sans rien écrire. Les trois ne se comportaient
 *    pas pareil et aucune des issues ne se voyait : une quantité forgée s'écrivait en base à la
 *    place de celle qui était saisie, un catalogue forgé vidait la colonne. Le contrôle pose
 *    d'abord son témoin, sinon un refus ne distinguerait pas la garde qui ferme du posté qui ne
 *    vise plus rien ;
 * 7. un contrat qui ne propose aucun produit ne se publie pas, et le refus porte sur les lignes et
 *    non sur la période ;
 * 8. une date de clôture postée **seule**, comme le fait le bloc « Les souscriptions » de l'écran
 *    Réglages, est jugée et non refusée. L'étape `inPeriod` exigeait la période construite dans le
 *    même geste, et cette route ne la construit pas : toute date non nulle était refusée, l'écran
 *    ne pouvant alors jamais fermer les souscriptions avant la fin de saison. Le contrôle joue les
 *    deux sens, la date dans la période et la date au-delà ;
 * 9. le plafond de lignes tient aussi sur le panneau d'ajout, qui n'en écrit qu'une et ne voit donc
 *    pas la liste que `synchronize()` compte d'un coup ;
 * 10. les distributions des contrats d'une liste se lisent en une fois et se répartissent ensuite
 *    sur la date de livraison : deux périodes qui se chevauchent reçoivent chacune les siennes, et
 *    le résultat est celui que la lecture contrat par contrat rendait ;
 * 11. une ligne **sans catalogue**, c'est-à-dire au prix de base du produit, est acceptée et écrite,
 *    champ vide comme champ absent, et sans avertissement PHP. C'est le choix coché par défaut du
 *    panneau d'ajout, et l'étape `attached` le comparait à `NULL` quand une propriété déléguée nulle
 *    arrive en élément vide : la garde ne se déclenchait jamais, la ligne était refusée et le
 *    `Warning` cassait le `JSON.parse` du client ;
 * 12. le même refus tient sur le panneau d'ajout, qui poste **à plat** et que la garde du Lib ne
 *    voyait pas : c'est là qu'un `catalog` forgé vidait la colonne et qu'un `number` forgé écrivait
 *    1.0 à la place de la quantité saisie. Le cast du cadriciel refuse désormais un tableau dans
 *    `build()`, et les deux chemins le reçoivent sans le connaître ;
 * 13. un `product` posté **à plat** sur la route de la table est refusé, et les lignes du contrat
 *    sont encore là après le refus. Les deux issues sans ce contrôle étaient mauvaises et ne se
 *    ressemblaient pas : lu comme une liste, il rendait le premier chiffre de l'identifiant ; lu
 *    comme une liste vide, il effaçait toutes les lignes, ce qu'une table réellement vide fait
 *    légitimement ;
 * 14. le bloc en tête de l'onglet Souscriptions d'un brouillon suit ses lignes et le droit de celui
 *    qui le lit. Sans ligne, il ne propose pas de publier et ramène là où la ligne s'ajoute ; avec
 *    une ligne, il ne l'ouvre plus. À un compte qui ne possède pas la structure productrice, il
 *    n'offre aucun geste. Le bloc offrait autrefois « Publier ce contrat » sous un contrat que
 *    `ContractLib::publish()` refuse ;
 * 15. les marches du tunnel qui s'atteignent hors de la fiche, ouvrir, régler et publier, sont fermées à
 *    un compte qui vend sans gérer la structure productrice, et ouvertes à celui qui la gère. Le bloc
 *    en tête des souscriptions compte sur ce refus : il n'offre aucun geste à qui ne peut pas ajouter
 *    de ligne, là où la marche 5 n'est lue que par celui qui peut. `page/contract.p.php` garde ces adresses par `canManage()` quand les quatre onglets de
 *    la fiche n'exigent que `canSelling()`, et rien ne le disait à qui les alignerait. La fiche est
 *    ouverte au même compte dans la même méthode : les refus et la porte commune des six adresses
 *    lèvent `NotAllowedAction`, donc sans ce témoin le contrôle passerait sur un compte sans droit.
 *    La troisième marche n'a pas de porte à elle, elle partage celle des onglets : c'est la bascule
 *    qui pèse le droit, et les deux sens sont éprouvés, sinon une bascule toujours fausse serait
 *    verte en privant le producteur de son tunnel ;
 * 16. un contrat ouvert aux souscriptions dans une AMAP fermée se montre fermé (`getStageShown()`),
 *    un contrat en cours le reste, et `getStage()`, que les calculs lisent, ne bouge pas.
 *
 * Décor : `DistributionFixtureTest` (la boutique de l'AMAP, son point de retrait, le calendrier et
 * une saison posée par le chemin du produit), plus les rattachements, les désignations et les
 * contrats que chaque méthode pose dans sa propre transaction.
 *
 * Lancement : dev/test package=amap file=Contract
 */
class ContractTest extends DistributionFixtureTest {

	use \shop\ShareFixture;

	public function testStageIsDerivedAndWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);

		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$this->assertEquals(Contract::DRAFT, $eContract->getStage(), 'un brouillon rend son état stocké');

		$this->open($eContract);

		$this->assertEquals(Contract::STAGE_OPEN, $eContract->getStage(), 'une période à venir : les souscriptions sont ouvertes');

		$this->movePeriod($eContract, $this->day(-30), $this->day(30));
		$this->assertEquals(Contract::STAGE_RUNNING, $eContract->getStage(), 'une période en cours');

		$this->movePeriod($eContract, $this->day(-120), $this->day(-30));
		$this->assertEquals(Contract::STAGE_FINISHED, $eContract->getStage(), 'une période écoulée');

		$this->assertEquals(
			Contract::OPEN,
			Contract::model()->select('status')->whereId($eContract['id'])->get()['status'],
			'l\'état dérivé a été écrit dans la colonne : il se périmerait et demanderait une tâche pour le tenir'
		);

		ContractLib::archive($eContract);

		$this->assertEquals(Contract::ARCHIVED, $eContract->getStage(), 'un archivé rend son état stocké, période écoulée ou non');

	}

	/**
	 * Un contrat ouvert aux souscriptions dans une AMAP fermée se montre fermé aux souscriptions :
	 * `acceptNewSubscription()` les refuse, et le dire ouvert promettrait un geste refusé. Un contrat
	 * en cours garde son état, et `getStage()`, que les calculs lisent, ne change pas.
	 */
	public function testStageShownClosesOpenContractOfClosedAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);

		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));
		$this->open($eContract);

		$eContract = ContractLib::getByProducerAndId($eProducer, $eContract['id']);
		$this->assertEquals(Contract::STAGE_OPEN, $eContract->getStageShown(), 'une AMAP active : le contrat se montre ouvert aux souscriptions');

		// En direct, comme `AmapCloseTest::setStatus()` : `StructureLib::close()` est le geste d'un écran
		// qui ne se joue pas dans la transaction d'un test, et `build()` n'aurait rien à vérifier sur un
		// statut que le test veut exactement.
		\structure\Structure::model()->update($this->getStructure($this->amap), ['status' => \structure\Structure::CLOSED]);

		$eContract = ContractLib::getByProducerAndId($eProducer, $eContract['id']);
		$this->assertEquals(Contract::STAGE_CLOSED, $eContract->getStageShown(), 'une AMAP fermée : le contrat se montre encore ouvert aux souscriptions');
		$this->assertEquals(Contract::STAGE_OPEN, $eContract->getStage(), 'l\'état des calculs a suivi l\'AMAP');

		$this->movePeriod($eContract, $this->day(-30), $this->day(30));
		$this->assertEquals(Contract::STAGE_RUNNING, $eContract->getStageShown(), 'un contrat en cours d\'une AMAP fermée ne se sert plus jusqu\'au bout de sa saison');

	}

	public function testDistributionsDerivedExcludesFourCases(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		if($cDistribution->count() < 5) {
			$this->assertFail('la saison n\'a pas assez de distributions pour distinguer les quatre exclusions');
			return;
		}

		$eDistributionIn = $this->nth($cDistribution, 1);
		$eDistributionOther = $this->nth($cDistribution, 2);
		$eDistributionCanceled = $this->nth($cDistribution, 3);
		$eDistributionOut = $this->nth($cDistribution, $cDistribution->count() - 1);

		$eProducer = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		// Le producteur du contrat tient trois dates, le second en tient une quatrième.
		$this->hold($eProducer, $cDistribution, $eDistributionIn, $eDistributionCanceled, $eDistributionOut);
		$this->hold($eProducerSecond, $cDistribution, $eDistributionOther);

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled]), Distribution::CANCELED);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($eDistributionIn),
			$this->getDeliveryDate($eDistributionCanceled)
		);

		$held = ContractLib::getDistributionsByContract($eContract)->getIds();

		$this->assertEquals([$eDistributionIn['id']], $held, 'le jeu dérivé ne retient pas exactement la distribution tenue, active et dans la période');
		$this->assertFalse(in_array($eDistributionOut['id'], $held, TRUE), 'une distribution hors de la période entre dans le contrat');
		$this->assertFalse(in_array($eDistributionOther['id'], $held, TRUE), 'une distribution tenue par un autre producteur entre dans le contrat');
		$this->assertFalse(in_array($eDistributionCanceled['id'], $held, TRUE), 'une distribution annulée entre dans le contrat');

		// Ce que la souscription annonce sous sa grille se lit au même point que le jeu lui-même : une
		// seconde requête ferait dériver la borne, et l'écran annoncerait un nombre de dates qu'il ne
		// montrerait pas.
		$this->assertEquals(
			[$eDistributionCanceled['id']],
			ContractLib::getDistributionsWithdrawnByContract($eContract)->getIds(),
			'le retrait ne rend pas exactement les distributions annulées de la période, tenues par le producteur du contrat'
		);

		// Le quatrième cas est celui d'un autre collectif : la borne est `DistributionHolder.producer`,
		// propre à un seul rattachement, donc à une seule AMAP. Un rattachement de la même structure
		// sur une autre AMAP ne peut rien ajouter ici.
		$this->assertEquals(
			$eProducer['id'],
			DistributionHolder::model()->select('producer')->whereDistribution($eDistributionIn)->get()['producer']['id'],
			'la désignation retenue n\'est pas celle du rattachement du contrat'
		);

	}

	public function testPublishRefusesWithoutHeldDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);

		// Une période qui ne couvre aucune distribution tenue : le producteur n'en tient aucune.
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		// ⚠️ `publish()` conclut par `$fw->validate()`, qui **lève** une `FailAction` : c'est la chaîne
		// d'erreur du produit, et un test qui ne l'attrape pas se compte comme une exception nue.
		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			ContractLib::publish($eContract);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'la publication n\'est pas refusée');
		$this->assertTrue($fw->has('Contract::distributions.held'), 'CL-05 ne refuse pas la publication d\'un contrat sans distribution tenue');

		$this->assertEquals(
			Contract::DRAFT,
			Contract::model()->select('status')->whereId($eContract['id'])->get()['status'],
			'le contrat refusé n\'est plus brouillon en base : le refus a écrit'
		);

	}

	public function testPublishPostsRangeOnceAndFillsDatesEachTime(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		if($cDistribution->count() < 4) {
			$this->assertFail('la saison n\'a pas assez de distributions pour donner une période à chacun des deux contrats');
			return;
		}

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, $cDistribution->count() - 1);

		$eProducer = $this->link($this->structureFirst);
		$this->hold($eProducer, $cDistribution, $eDistributionFirst, $eDistributionSecond);

		// ⚠️ Un catalogue **neuf**, et non celui du décor : `catalog()` pose déjà son rayon sur la
		// boutique et `createCollection()` garnit toutes les dates avec, donc la prémisse « rien n'est
		// garni » serait fausse et le contrôle ne prouverait rien.
		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$eContractFirst = $this->contract($eProducer, $this->getDeliveryDate($eDistributionFirst), $this->getDeliveryDate($eDistributionFirst));
		$this->line($eContractFirst, $eProduct, $eCatalog);

		$fw = new \FailWatch();

		ContractLib::publish($eContractFirst);

		$this->assertTrue($fw->ok(), 'la première publication est refusée : '.json_encode($fw->get()));

		$ranges = $this->countRanges($eShop, $eCatalog);

		$this->assertEquals(1, $ranges, 'la première publication ne pose pas le rayon du catalogue');
		$this->assertTrue($this->hasCatalogOnDate($eDistributionFirst, $eCatalog), 'la date du premier contrat n\'est pas garnie');
		$this->assertFalse($this->hasCatalogOnDate($eDistributionSecond, $eCatalog), 'une date hors du premier contrat est garnie : le cas ne prouverait rien ensuite');

		$eContractSecond = $this->contract($eProducer, $this->getDeliveryDate($eDistributionSecond), $this->getDeliveryDate($eDistributionSecond));
		$this->line($eContractSecond, $eProduct, $eCatalog);

		ContractLib::publish($eContractSecond);

		$this->assertTrue($fw->ok(), 'la seconde publication est refusée : '.json_encode($fw->get()));

		$this->assertEquals(1, $this->countRanges($eShop, $eCatalog), 'la seconde publication repose un rayon : UNIQUE(shop, catalog) le refuserait');
		$this->assertTrue($this->hasCatalogOnDate($eDistributionSecond, $eCatalog), 'la date du second contrat n\'est pas garnie : le second contrat serait muet');

	}

	public function testShopShareFollowsProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);

		$this->assertEquals(1, $this->countShares($eShop, $this->structureFirst), 'le rattachement n\'inscrit pas la structure à la boutique du collectif');

		ProducerLib::archive($eProducer);

		$this->assertEquals(0, $this->countShares($eShop, $this->structureFirst), 'le retrait ne désinscrit pas la structure de la boutique');

		ProducerLib::restore($eProducer);

		$this->assertEquals(1, $this->countShares($eShop, $this->structureFirst), 'la réactivation ne réinscrit pas la structure');

		// Le cas dur : réactiver un rattachement dont la participation n'a jamais été retirée.
		// `ShopLib::joinShared()` avale la `DuplicateException`, mais c'est la transaction de
		// `restore()` qui doit survivre, ce que seule une relecture en base montre.
		ProducerLib::archive($eProducer);
		\shop\ShareLib::clearCache($eShop);

		$this->joinAsProducer($eShop, $this->getStructure($this->structureFirst));
		\shop\ShareLib::clearCache($eShop);

		ProducerLib::restore($eProducer);
		\shop\ShareLib::clearCache($eShop);

		$this->assertEquals(1, $this->countShares($eShop, $this->structureFirst), 'la réactivation d\'un producteur déjà participant laisse deux participations, ou aucune');

		$this->assertEquals(
			Producer::ACTIVE,
			Producer::model()->select('status')->whereId($eProducer['id'])->get()['status'],
			'la réactivation n\'est pas en base : le doublon de participation a emporté sa transaction'
		);

	}

	public function testSynchronizeRefusesNestedPostOnEveryField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);

		$posted = [
			'product' => [0 => $eProduct['id']],
			'catalog' => [0 => $eCatalog['id']],
			'number' => [0 => 5]
		];

		// Le témoin se joue en premier et il n'est pas décoratif : sans lui, un refus ne distinguerait
		// pas « la garde ferme » de « le posté ne vise plus rien ».
		$fw = new \FailWatch();

		ContractProductLib::synchronize($eContract, $posted);

		$this->assertTrue($fw->ok(), 'la liste postée est refusée : '.json_encode($fw->get()));
		$this->assertEquals(5.0, $this->getLineNumber($eContract), 'la quantité postée n\'est pas écrite en base : le témoin ne vise rien, et les refus qui suivent ne prouveraient rien');

		foreach(ContractProductLib::getPropertiesCreateByContract($eContract) as $property) {

			$forged = $posted;
			$forged[$property] = [0 => [0 => $posted[$property][0]]];

			$warnings = [];

			// ⚠️ L'absence d'avertissement fait partie de ce qui se prouve, et aucune assertion sur le
			// refus ne la couvre : `Warning` et notice s'écrivent dans le corps de la réponse avant le
			// JSON de la chaîne ajax, où ils cassent le `JSON.parse` du client. Le refus serait alors
			// correct côté serveur et l'écran se figerait sans rien dire.
			set_error_handler(function(int $level, string $message) use (&$warnings) {

				$warnings[] = $message;

				return TRUE;

			});

			$fw = new \FailWatch();
			$refused = FALSE;

			try {
				ContractProductLib::synchronize($eContract, $forged);
			} catch(\FailAction) {
				$refused = TRUE;
			} finally {
				restore_error_handler();
			}

			$this->assertTrue($refused, $property.'[0][0] n\'est pas refusé');
			$this->assertTrue($fw->has('ContractProduct::'.$property.'.check'), $property.'[0][0] ne remonte pas son refus sous son champ');
			$this->assertEquals([], $warnings, $property.'[0][0] laisse passer un avertissement PHP : '.implode(' · ', $warnings));
			$this->assertEquals(5.0, $this->getLineNumber($eContract), $property.'[0][0] a écrit en base : la ligne saisie a été remplacée par une valeur forgée');

		}

	}

	/**
	 * Le même refus sur le panneau d'ajout, qui poste **à plat** (`number=5`) et non indexé.
	 *
	 * C'est le chemin qu'une garde logée dans le Lib ne voyait pas, et la mesure du 2026-09-22 y a
	 * trouvé des issues qu'aucun refus n'arrêtait : `number[]` écrit 1.0 à la place de la quantité
	 * saisie, et `catalog[]` vide la colonne. Le cast du cadriciel refuse désormais un tableau, donc `build()` le porte pour les deux
	 * chemins : ce test tient le panneau, `testSynchronizeRefusesNestedPostOnEveryField()` la liste
	 * indexée.
	 */
	public function testCreateProductRefusesArrayOnEveryField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);

		$posted = [
			'product' => $eProduct['id'],
			'catalog' => $eCatalog['id'],
			'number' => 5
		];

		// Le trajet réel du panneau, plafond et écriture compris, et non le seul `build()` : le refus
		// doit arrêter avant `create()`, ce qu'un test arrêté au build ne saurait pas dire.
		$panel = function(array $input) use ($eContract): array {

			$warnings = [];

			// ⚠️ L'absence d'avertissement fait partie de ce qui se prouve : `Warning` et notice
			// s'écrivent dans le corps avant le JSON de la chaîne ajax, où ils cassent le
			// `JSON.parse` du client. Le refus serait alors juste côté serveur et l'écran se figerait
			// sans rien dire.
			set_error_handler(function(int $level, string $message) use (&$warnings) {

				$warnings[] = $message;

				return TRUE;

			});

			$fw = new \FailWatch();
			$refused = FALSE;

			try {
				ContractProductLib::createFromInput($eContract, $input);
			} catch(\FailAction) {
				$refused = TRUE;
			} finally {
				restore_error_handler();
			}

			return [$refused, $fw, $warnings];

		};

		// Le témoin se joue en premier : sans lui, un refus ne distinguerait pas « la règle ferme » de
		// « le posté ne vise plus rien ».
		[$refused, $fw, $warnings] = $panel($posted);

		$this->assertEquals([], $warnings, 'le témoin laisse passer un avertissement PHP : '.implode(' · ', $warnings));
		$this->assertFalse($refused, 'le panneau refuse une ligne légitime : '.implode(', ', array_map(fn($fail) => $fail[1], $fw->get())));
		$this->assertEquals(5.0, $this->getLineNumber($eContract), 'le témoin n\'écrit pas la quantité postée : les refus qui suivent ne prouveraient rien');

		foreach(ContractProductLib::getPropertiesCreateByContract($eContract) as $property) {

			$forged = $posted;
			$forged[$property] = [$posted[$property]];

			[$refused, $fw, $warnings] = $panel($forged);

			$this->assertTrue($refused, $property.' posté en tableau n\'est pas refusé');
			$this->assertTrue($fw->has('ContractProduct::'.$property.'.check'), $property.' posté en tableau ne remonte pas son refus sous son champ');
			$this->assertEquals([], $warnings, $property.' posté en tableau laisse passer un avertissement PHP : '.implode(' · ', $warnings));
			$this->assertEquals(1, $this->countLines($eContract), $property.' posté en tableau a écrit une ligne malgré le refus');

		}

	}

	/**
	 * La route de la table reçoit un `product` posté **à plat**, et non en rangs.
	 *
	 * Les deux issues sans refus sont mauvaises et se ressemblent peu : traitée comme une liste, la
	 * chaîne rendait un rang dont la lecture donnait son premier chiffre ; traitée comme une liste
	 * vide, elle effacerait toutes les lignes du contrat, ce que la méthode fait légitimement quand
	 * la table n'a plus aucun rang. Le test tient donc les deux bouts : le refus, et les lignes
	 * encore là après lui.
	 */
	public function testSynchronizeRefusesFlatPost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);

		// Le témoin pose la ligne que le refus devra laisser intacte.
		$fw = new \FailWatch();

		ContractProductLib::synchronize($eContract, [
			'product' => [0 => $eProduct['id']],
			'catalog' => [0 => $eCatalog['id']],
			'number' => [0 => 5]
		]);

		$this->assertTrue($fw->ok(), 'la liste postée est refusée : '.json_encode($fw->get()));
		$this->assertEquals(5.0, $this->getLineNumber($eContract), 'le témoin n\'écrit pas sa ligne, et le refus qui suit ne prouverait rien');

		$warnings = [];

		set_error_handler(function(int $level, string $message) use (&$warnings) {

			$warnings[] = $message;

			return TRUE;

		});

		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			ContractProductLib::synchronize($eContract, [
				'product' => (string)$eProduct['id'],
				'catalog' => (string)$eCatalog['id'],
				'number' => '5'
			]);
		} catch(\FailAction) {
			$refused = TRUE;
		} finally {
			restore_error_handler();
		}

		$this->assertTrue($refused, 'un product posté à plat n\'est pas refusé');
		$this->assertTrue($fw->has('ContractProduct::malformed'), 'un product posté à plat ne remonte pas son refus');
		$this->assertFalse($fw->has('ContractProduct::product.check'), 'le refus de la table entière se pose sur un rang, alors qu\'il vise la liste');
		$this->assertEquals([], $warnings, 'un product posté à plat laisse passer un avertissement PHP : '.implode(' · ', $warnings));
		$this->assertEquals(5.0, $this->getLineNumber($eContract), 'un product posté à plat a effacé les lignes du contrat');

		// La liste vraiment vide, elle, reste un choix légitime : elle efface, et c'est le seul chemin
		// qui efface.
		$fw = new \FailWatch();

		ContractProductLib::synchronize($eContract, []);

		$this->assertTrue($fw->ok(), 'une liste vide est refusée : '.json_encode($fw->get()));
		$this->assertEquals(NULL, $this->getLineNumber($eContract), 'une liste vide n\'efface plus les lignes du contrat');

	}

	/**
	 * Le même contrôle que sur `ContractProduct` : chaque propriété que le module construit, postée
	 * en tableau, est refusée **sous son nom** par le cast du cadriciel (`ModuleModel::isCastable()`),
	 * avec un message, sans avertissement PHP. Les trois propriétés qui reçoivent légitimement un
	 * tableau ne s'éprouvent pas ici : leur contrôle juge le contenu de la liste, pas sa forme.
	 *
	 * ⚠️ L'absence d'avertissement fait partie de ce qui se prouve, pour la raison qu'expose
	 * `testCreateProductRefusesArrayOnEveryField()` : un refus juste côté serveur laisserait l'écran
	 * se figer sans rien dire.
	 */
	public function testForgedArraysAreRefusedOnEveryBuiltProperty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$build = function(string $property, mixed $value) use ($eContract): array {

			$warnings = [];

			set_error_handler(function(int $level, string $message) use (&$warnings) {

				$warnings[] = $message;

				return TRUE;

			});

			$fw = new \FailWatch();

			try {
				$eContract->build([$property], [$property => $value]);
			} finally {
				restore_error_handler();
			}

			return [$fw, $warnings];

		};

		// Ce que la page pose avant de construire, et non deux collections vides choisies ici : trois
		// étapes nommées réclament leur liste par `expects()` avant même de regarder la valeur, et
		// `ElementException` ne passe pas par le `catch` de `build()`, donc une liste manquante
		// n'échouerait pas, elle **avorterait la méthode** au milieu de la boucle, en laissant croire
		// que les propriétés suivantes ont été éprouvées.
		ContractLib::prepareSettings($eContract);

		$properties = array_unique([...ContractLib::getPropertiesCreate(), ...ContractLib::getPropertiesUpdate()]);
		$propertiesArray = ['paymentMethods', 'paymentDates', 'paymentCounts'];

		$this->assertTrue(count($properties) > count($propertiesArray), 'la boucle ne garderait aucune propriété : les refus qui suivent ne prouveraient rien');

		// Sous le report, l'étape `postponed` vide `absencesMin` avant le cast, et la valeur postée,
		// tableau compris, n'est alors jamais lue : c'est sous la déduction que le cast la juge.
		$eContract['absence'] = Contract::DEDUCT;

		foreach($properties as $property) {

			if(in_array($property, $propertiesArray, TRUE)) {
				continue;
			}

			[$fw, $warnings] = $build($property, ['forgé']);

			$this->assertTrue($fw->has('Contract::'.$property.'.check'), $property.' posté en tableau ne remonte pas son refus sous son champ');
			$this->assertTrue(AlertUi::getError('Contract::'.$property.'.check') !== NULL, $property.' lève un refus qui n\'a pas de message dans ui/Alert.u.php, donc un refus qui remonte `NULL` et ne s\'affiche pas');
			$this->assertEquals([], $warnings, $property.' posté en tableau laisse passer un avertissement PHP : '.implode(' · ', $warnings));

		}

	}

	public function testPublishRefusesWithoutProductLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$this->shop($eStructureAmap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		if($cDistribution->empty()) {
			$this->assertFail('la saison n\'a aucune distribution : le refus porterait sur la période et non sur les lignes');
			return;
		}

		$eDistribution = $this->nth($cDistribution, 0);

		$eProducer = $this->link($this->structureFirst);
		$this->hold($eProducer, $cDistribution, $eDistribution);

		$eContract = $this->contract($eProducer, $this->getDeliveryDate($eDistribution), $this->getDeliveryDate($eDistribution));

		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			ContractLib::publish($eContract);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'un contrat sans ligne de produit se publie');
		$this->assertTrue($fw->has('Contract::products.empty'), 'le refus ne porte pas sur les lignes');
		$this->assertFalse($fw->has('Contract::distributions.held'), 'la période est refusée aussi : le contrat de ce contrôle couvre pourtant une distribution tenue');

		$this->assertEquals(
			Contract::DRAFT,
			Contract::model()->select('status')->whereId($eContract['id'])->get()['status'],
			'le contrat refusé n\'est plus brouillon en base : le refus a écrit'
		);

	}

	/**
	 * Le même refus sur `ORDER_BY_DATE`, et c'est une décision plutôt qu'une répétition. Le describer
	 * dit de ce profil que « la vente naît vide », ce qui a fait croire qu'un contrat sans ligne
	 * pouvait s'y publier : la vente qu'une distribution engendre pour l'adhérent et les lignes du
	 * contrat sont deux objets, et ce que l'une accepte n'autorise rien sur les autres. Publier sans
	 * ligne ferait partir chez les adhérents un contrat où rien ne se commande.
	 *
	 * Ce contrôle existe pour qu'une branche de profil ajoutée à `publish()` tombe au rouge : la règle
	 * est la même pour les trois, et un refus conditionnel en ferait trois à tenir d'accord.
	 */
	public function testPublishRefusesWithoutProductLineOnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$this->shop($eStructureAmap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		if($cDistribution->empty()) {
			$this->assertFail('la saison n\'a aucune distribution : le refus porterait sur la période et non sur les lignes');
			return;
		}

		$eDistribution = $this->nth($cDistribution, 0);

		$eProducer = $this->link($this->structureFirst);
		$this->hold($eProducer, $cDistribution, $eDistribution);

		$eContract = $this->contract($eProducer, $this->getDeliveryDate($eDistribution), $this->getDeliveryDate($eDistribution), Contract::ORDER_BY_DATE);

		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			ContractLib::publish($eContract);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'un contrat Commande par date sans ligne se publie');
		$this->assertTrue($fw->has('Contract::products.empty'), 'le refus ne porte pas sur les lignes');

		$this->assertEquals(
			Contract::DRAFT,
			Contract::model()->select('status')->whereId($eContract['id'])->get()['status'],
			'le contrat refusé n\'est plus brouillon en base : le refus a écrit'
		);

	}

	public function testTheTunnelIsClosedToWhoSellsWithoutManaging(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$urlOpen = ltrim(ContractUi::urlCreate($eStructureProducer, $eProducer), '/');
		$urlPayment = ltrim(ContractUi::urlPayment($eStructureProducer, $eContract), '/');
		$urlPublish = ltrim(ContractUi::urlPublish($eStructureProducer, $eContract), '/');
		$urlSheet = ltrim(ContractUi::urlContract($eStructureProducer, $eContract), '/');

		$this->assertTrue($this->executePage($urlOpen, [], 'GET')[0] !== \NotAllowedAction::class, 'le tunnel se refuse à celui qui tient la structure productrice');
		$this->assertEquals(\ViewAction::class, $this->executePage($urlPayment, [], 'GET')[0], 'la marche 4 se refuse à celui qui tient la structure productrice');
		$this->assertEquals(\ViewAction::class, $this->executePage($urlPublish, [], 'GET')[0], 'la marche 5 se refuse à celui qui tient la structure productrice');

		// Le rôle permanent d'une structure productrice porte `selling` sans faire administrateur, et il
		// n'a pas de `fqn` : il se cherche donc par ses droits, son nom étant traduit. Le membre se pose
		// ici et non dans la fixture, où `userEmployee` sert de compte sans structure à d'autres
		// contrôles qui le décrivent ainsi.
		$cRoleSelling = \structure\RoleLib::getByStructure($eStructureProducer, withAdmin: FALSE)
			->find(fn(\structure\Role $eRole) => $eRole['selling'] === TRUE);

		$this->assertTrue($cRoleSelling->notEmpty(), 'la structure productrice n\'a aucun rôle commercial non administrateur : le contrôle ne peut pas se poser');

		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructureProducer, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureProducer,
			'role' => $cRoleSelling->first(),
			'status' => \structure\Member::IN
		])));

		$this->connect($this->userEmployee);

		// Les marches et la porte commune des six adresses lèvent `NotAllowedAction` : sans témoin
		// que ce compte passe la porte, un membre jamais créé rendrait les deux refus suivants pour la
		// mauvaise raison, et le contrôle serait vert sur un compte qui ne vend même pas.
		$this->assertEquals(\DynamicAction::class, $this->executePage($urlSheet, [], 'GET')[0], 'la fiche se refuse à un compte qui vend sans gérer, alors que c\'est elle qui lui sert les mots de la marche 5');

		$this->assertEquals(\NotAllowedAction::class, $this->executePage($urlOpen, [], 'GET')[0], 'le tunnel s\'ouvre à un compte qui vend sans gérer, alors que l\'écriture de la marche 2 la refusera');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage($urlPayment, [], 'GET')[0], 'la marche 4 s\'ouvre à un compte qui vend sans gérer, alors que l\'écriture du règlement la refusera');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage($urlPublish, [], 'GET')[0], 'la marche 5 s\'ouvre à un compte qui vend sans gérer, alors que la fiche compte sur ce refus pour ne pas lui servir les mots de la marche');

		// La troisième marche n'a pas de porte à elle : elle partage celle des onglets, et c'est la
		// bascule qui doit peser le droit. Les deux sens dans le même contrôle, sinon une bascule
		// toujours fausse serait verte ici et priverait le producteur de son tunnel.
		$urlProducts = ltrim(ContractUi::urlContract($eStructureProducer, $eContract, 'produits'), '/');

		$tunnel = fn() => new \ReflectionProperty(\ViewAction::class, 'data')
			->getValue($this->executePageAction($urlProducts, [], 'GET'))
			->tunnel;

		$this->assertFalse($tunnel(), 'la marche 3 se rend à un compte qui vend sans gérer, alors que ses deux voisines lui répondent 403 et que son dernier geste promet un brouillon qu\'il ne peut pas écrire');

		$this->connect($this->userProducer);

		$this->assertTrue($tunnel(), 'la marche 3 ne se rend plus à qui gère la structure productrice');

	}

	public function testDraftSubscriptionsBlockFollowsTheLinesAndTheReaderRight(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le propriétaire de la structure productrice, et non le compte des autres contrôles : le bloc
		// n'offre ses deux gestes qu'à `canManage()`, et un non propriétaire les verrait tous les deux
		// absents pour une raison qui n'est pas celle qu'on éprouve ici.
		//
		// La saison est tenue par le producteur : sans distribution livrée sur sa période, le brouillon
		// ne se publierait pas, pour une raison qui n'est pas non plus celle qu'on éprouve ici.
		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$this->hold($eProducer, $cDistribution, $this->nth($cDistribution, 0), $this->nth($cDistribution, $cDistribution->count() - 1));

		$this->connect($this->userProducer);

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)));

		// Ce que le bloc lit, et sans quoi il lèverait : `cContractProduct` et `cDistribution` viennent
		// de la préparation commune aux quatre onglets, les trois autres de celle de l'onglet
		// Souscriptions lui-même. Les trois dernières sont posées par les mêmes appels que la page,
		// plutôt que par des chiffres écrits ici, qui mentiraient le jour où la règle bougerait.
		$eContract['cSubscription'] = new \Collection();
		$eContract['cContractProduct'] = new \Collection();
		$eContract['cDistribution'] = ContractLib::getDistributionsByContract($eContract);
		$eContract['placesLeft'] = SubscriptionLib::getPlacesLeft($eContract);
		$eContract['pointsServed'] = ProducerLib::getPointsByAmap($eProducer['amap'])->count();

		$empty = new ContractUi()->getSubscriptions($eStructureProducer, $eContract);

		$this->assertFalse(str_contains($empty, 'contract:doPublish'), 'la fiche d\'un brouillon sans ligne propose encore de le publier, ce que ContractLib::publish() refuse ensuite');
		$this->assertTrue(str_contains($empty, ContractProductUi::urlCreate($eContract)), 'le bloc n\'ouvre pas le panneau où la ligne s\'ajoute');

		// Le quatrième état du bloc, celui où il n'y a rien à cliquer : sans ligne et lu par qui ne gère
		// pas. La marche 5 du tunnel ne le connaît pas, `page/contract.p.php` la gardant par
		// `canManage()`.
		$this->connect(self::USER);

		$emptyRead = new ContractUi()->getSubscriptions($eStructureProducer, $eContract);

		$this->assertFalse(str_contains($emptyRead, ContractProductUi::urlCreate($eContract)), 'le bloc propose un geste à un lecteur qui n\'en a aucun');

		$this->connect($this->userProducer);

		$this->line($eContract, $this->product(), new \catalog\Catalog());

		$cContractProduct = ContractProductLib::getByContract($eContract);
		SubscriptionLib::fillProductStructure($eContract, $cContractProduct);
		ContractProductLib::applyPrices($cContractProduct);
		$eContract['cContractProduct'] = $cContractProduct;

		$full = new ContractUi()->getSubscriptions($eStructureProducer, $eContract);

		$this->assertFalse(str_contains($full, 'contract:doPublish'), 'le corps du brouillon qui porte une ligne double de nouveau le « Publier » de l\'en-tête');
		$this->assertFalse(str_contains($full, ContractProductUi::urlCreate($eContract)), 'le brouillon qui porte une ligne ouvre encore le panneau où la ligne s\'ajoute');

		// Le même contrat lu par un compte qui n'est pas propriétaire de la structure productrice : le
		// geste suit le droit du lecteur, comme dans la branche d'un contrat ouvert.
		$this->connect(self::USER);

		$read = new ContractUi()->getSubscriptions($eStructureProducer, $eContract);

		$this->assertFalse(str_contains($read, 'contract:doPublish'), 'un lecteur qui n\'est pas propriétaire se voit proposer de publier');

	}

	public function testSubscriptionEndAtIsJudgedWhenPostedAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		ContractLib::prepareSettings($eContract);

		// Les quatre propriétés que l'écran des réglages construit pour les souscriptions, et la période
		// n'en est pas : c'est ce qui manquait à l'étape `inPeriod` pour juger la date au lieu de la
		// refuser.
		$properties = ['places', 'subscriptionEndAt', 'subscriptionDelay', 'subscriptionLate'];

		$posted = [
			'places' => '12',
			'subscriptionEndAt' => $this->day(90),
			'subscriptionDelay' => '',
			'subscriptionLate' => Contract::DENIED,
		];

		$fw = new \FailWatch();

		$eContract->build($properties, $posted);

		$this->assertTrue($fw->ok(), 'une clôture comprise dans la période est refusée : '.implode(', ', array_map(fn($fail) => $fail[1], $fw->get())));

		ContractLib::update($eContract, $properties);

		$this->assertEquals(
			$this->day(90),
			Contract::model()->select('subscriptionEndAt')->whereId($eContract['id'])->get()['subscriptionEndAt'],
			'la date de clôture n\'est pas écrite en base'
		);

		// L'autre sens, sinon le contrôle ne distinguerait pas une règle qui juge d'une règle qui ne
		// tourne plus : la même route, une clôture postérieure à la fin de période.
		$fw = new \FailWatch();

		$eContract->build($properties, ['subscriptionEndAt' => $this->day(150)] + $posted);

		$this->assertTrue($fw->has('Contract::subscriptionEndAt.inPeriod'), 'une clôture postérieure à la fin de période est acceptée');

		$this->assertEquals(
			$this->day(90),
			Contract::model()->select('subscriptionEndAt')->whereId($eContract['id'])->get()['subscriptionEndAt'],
			'le refus a tout de même écrit en base'
		);

	}

	public function testPanelRefusesTheLineOverTheLimit(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		for($rank = 0; $rank < ContractProduct::LIMIT - 1; $rank++) {
			$this->line($eContract, $this->product(), new \catalog\Catalog());
		}

		// Le plafond se juge sur le trajet réel du panneau, et non par un appel direct au contrôle :
		// tant qu'il vivait dans la page, rien ne prouvait qu'un autre appelant le traverserait.
		$fw = new \FailWatch();

		ContractProductLib::createFromInput($eContract, [
			'product' => $this->product()['id'],
			'catalog' => '',
			'number' => ''
		]);

		$this->assertTrue($fw->ok(), 'la ligne qui atteint le plafond est refusée avant lui : '.json_encode($fw->get()));
		$this->assertEquals(ContractProduct::LIMIT, $this->countLines($eContract), 'la ligne qui atteint le plafond n\'est pas écrite');

		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			ContractProductLib::createFromInput($eContract, [
				'product' => $this->product()['id'],
				'catalog' => '',
				'number' => ''
			]);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'la ligne de trop n\'est pas refusée');
		$this->assertTrue($fw->has('ContractProduct::tooMany'), 'la ligne de trop passe le plafond, que le panneau ajoute une à une');
		$this->assertEquals(ContractProduct::LIMIT, $this->countLines($eContract), 'la ligne de trop a été écrite malgré le refus');

	}

	/**
	 * Le geste ordinaire du panneau sur un produit que le contrat porte déjà.
	 *
	 * `UNIQUE(contract, product)` le refusait par une `DuplicateException` que rien n'attrapait :
	 * hors de la chaîne d'erreur, donc une erreur PHP nue à l'écran et un `JSON.parse` cassé chez le
	 * client. Le panneau ne propose plus ces produits, mais le filet se prouve ici, sur le trajet que
	 * le POST rejoué et la course de deux onglets empruntent encore.
	 *
	 * ⚠️ Seul `\FailAction` est attrapé : une `DuplicateException` qui repasserait ferait sortir le
	 * test en erreur, et c'est voulu. C'est elle que le filet doit remplacer.
	 */
	public function testPanelRefusesTheProductAlreadyOnTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);

		$posted = [
			'product' => $eProduct['id'],
			'catalog' => $eCatalog['id'],
			'number' => 5
		];

		$panel = function(array $input) use ($eContract): array {

			$warnings = [];

			set_error_handler(function(int $level, string $message) use (&$warnings) {

				$warnings[] = $message;

				return TRUE;

			});

			$fw = new \FailWatch();
			$refused = FALSE;

			try {
				ContractProductLib::createFromInput($eContract, $input);
			} catch(\FailAction) {
				$refused = TRUE;
			} finally {
				restore_error_handler();
			}

			return [$refused, $fw, $warnings];

		};

		[$refused, $fw, $warnings] = $panel($posted);

		$this->assertFalse($refused, 'le panneau refuse la première ligne : '.implode(', ', array_map(fn($fail) => $fail[1], $fw->get())));
		$this->assertEquals(1, $this->countLines($eContract), 'la première ligne n\'est pas écrite : le refus qui suit ne prouverait rien');

		[$refused, $fw, $warnings] = $panel($posted);

		$this->assertTrue($refused, 'le produit déjà au contrat n\'est pas refusé');
		$this->assertTrue($fw->has('ContractProduct::product.existing'), 'le produit déjà au contrat ne remonte pas son refus sous son champ : '.json_encode($fw->get()));
		$this->assertEquals([], $warnings, 'le produit déjà au contrat laisse passer un avertissement PHP : '.implode(' · ', $warnings));
		$this->assertEquals(1, $this->countLines($eContract), 'le produit déjà au contrat a écrit une seconde ligne malgré le refus');

	}

	/**
	 * Ce que le panneau propose et ce que le build accepte ne sont pas la même liste, et le test tient
	 * les deux : l'exclusion posée dans la liste des vendables aurait fait refuser par l'étape
	 * `sellable` toutes les lignes que l'onglet Produits reposte.
	 */
	public function testPanelOffersOnlyTheProductsTheContractDoesNotHold(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eProductHeld = $this->product();
		$eProductFree = $this->product();

		$this->line($eContract, $eProductHeld, new \catalog\Catalog());

		$cProductSellable = ContractProductLib::getSellableProductsByContract($eContract);
		$cProductAddable = ContractProductLib::getAddableProductsByContract($eContract, $cProductSellable);

		$this->assertFalse($cProductAddable->offsetExists($eProductHeld['id']), 'le panneau propose encore un produit déjà au contrat');
		$this->assertTrue($cProductAddable->offsetExists($eProductFree['id']), 'le panneau ne propose plus un produit qui n\'est pas au contrat');
		$this->assertTrue($cProductSellable->offsetExists($eProductHeld['id']), 'la liste que lit l\'étape `sellable` a perdu le produit déjà au contrat : l\'onglet Produits refuserait ses propres lignes');

		// L'élément est celui que la route monte quand le panneau s'ouvre sans produit choisi : un
		// élément nu ferait lever la lecture du prix, et le contrôle sortirait en erreur au lieu de
		// juger ce qu'il vise.
		$eContractProductEmpty = new ContractProduct([
			'contract' => $eContract,
			'product' => new \product\Product(),
			'catalog' => new \catalog\Catalog(),
			'number' => NULL
		]);

		// Les unités sont des lignes du producteur, qui les lit
		$cUnit = $this->inStructure($eProducer['producer'], fn() => \product\UnitLib::getByStructure($eProducer['producer']));

		// Deux chemins exclusifs quand un produit reste à rattacher, un formulaire chacun sur sa propre
		// action (choix 8 du lot K, tranché le 02/10) : aucun champ caché ne fait passer
		// deux jeux de propriétés par la même action.
		$cProductOne = new \Collection([$eProductFree['id'] => $cProductAddable[$eProductFree['id']]]);

		// Le panneau rendu est celui du producteur : l'onglet « Nouveau produit » suit
		// `Contract::assertUpdate()`, que le bureau connecté pour le décor n'a pas.
		$this->connect($this->userProducer);

		$bodyBoth = new ContractProductUi()->create($eContract, $eContractProductEmpty, ContractProductLib::getPropertiesQuantity($eContract), $cProductOne, new \Collection(), $cUnit, ContractProductLib::getNewProduct($eContract))->body;

		$this->assertTrue(str_contains($bodyBoth, 'contract:doCreateProduct'), 'le chemin du produit existant ne poste plus sur doCreateProduct');
		$this->assertTrue(str_contains($bodyBoth, 'contract:doCreateNewProduct'), 'le chemin du nouveau produit ne poste plus sur doCreateNewProduct');
		$this->assertFalse(str_contains($bodyBoth, 'name="source"'), 'un champ caché fait de nouveau passer les deux chemins par la même action');
		$this->assertTrue(
			str_contains($bodyBoth, 'data-tab="existing"><fieldset>') and
			str_contains($bodyBoth, 'data-tab="new"><fieldset disabled>'),
			'le panneau ne s\'ouvre plus sur le produit existant, ou le nouveau produit n\'est plus désactivé au départ'
		);

		// Sans produit à rattacher, que la structure n'en ait aucun ou que le contrat les porte tous,
		// la création vient seule : un onglet qui ne mènerait à rien n'a pas à être proposé.
		$bodyAlone = new ContractProductUi()->create($eContract, $eContractProductEmpty, ContractProductLib::getPropertiesQuantity($eContract), new \Collection(), new \Collection(), $cUnit, ContractProductLib::getNewProduct($eContract))->body;

		$this->assertFalse(str_contains($bodyAlone, 'name="product"'), 'le panneau garde une liste que rien ne peut remplir');
		$this->assertTrue(str_contains($bodyAlone, 'contract:doCreateNewProduct'), 'le panneau sans produit à rattacher n\'offre plus d\'en créer un');
		$this->assertFalse(str_contains($bodyAlone, 'produits"'), 'le panneau renvoie encore vers la liste des produits, hors du contrat');

	}

	public function testDistributionsAreSplitFromASingleRead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$this->shop($eStructureAmap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 8);

		if($cDistribution->count() < 8) {
			$this->assertFail('la saison n\'a pas assez de distributions pour poser deux périodes qui se chevauchent');
			return;
		}

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionMiddle = $this->nth($cDistribution, 3);
		$eDistributionLast = $this->nth($cDistribution, 7);

		$eProducer = $this->link($this->structureFirst);
		$this->hold($eProducer, $cDistribution, $eDistributionFirst, $eDistributionMiddle, $eDistributionLast);

		// Deux périodes qui se chevauchent sur la distribution du milieu : une borne large les couvre
		// toutes les deux, et c'est la répartition qui doit les distinguer.
		$eContractEarly = $this->contract($eProducer, $this->getDeliveryDate($eDistributionFirst), $this->getDeliveryDate($eDistributionMiddle));
		$eContractLate = $this->contract($eProducer, $this->getDeliveryDate($eDistributionMiddle), $this->getDeliveryDate($eDistributionLast));

		$cContract = new \Collection([$eContractEarly, $eContractLate]);

		ContractLib::applyDistributions($cContract);

		$this->assertEquals(
			[$eDistributionFirst['id'], $eDistributionMiddle['id']],
			$eContractEarly['cDistribution']->getIds(),
			'la première période reçoit autre chose que ses deux distributions tenues'
		);

		$this->assertEquals(
			[$eDistributionMiddle['id'], $eDistributionLast['id']],
			$eContractLate['cDistribution']->getIds(),
			'la seconde période reçoit autre chose que ses deux distributions tenues'
		);

		$this->assertEquals(
			ContractLib::getDistributionsByContract($eContractEarly)->getIds(),
			$eContractEarly['cDistribution']->getIds(),
			'la répartition d\'une lecture unique diverge de la lecture contrat par contrat'
		);

	}

	public function testLineWithoutCatalogIsAccepted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eProduct = $this->product();

		$warnings = [];

		set_error_handler(function(int $level, string $message) use (&$warnings) {

			$warnings[] = $message;

			return TRUE;

		});

		$fw = new \FailWatch();

		$eContractProduct = new ContractProduct([
			'contract' => $eContract,
			'cProductSellable' => ContractProductLib::getSellableProductsByContract($eContract),
			'ccOfferAvailable' => ContractProductLib::getOffersByContract($eContract),
			'productsPosted' => [$eProduct['id']]
		]);

		try {
			$eContractProduct->build(ContractProductLib::getPropertiesCreate(), [
				'product' => $eProduct['id'],
				'catalog' => '',
				'number' => 2
			]);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'une ligne au prix de base laisse passer un avertissement PHP, qui casse le JSON.parse du client : '.implode(' · ', $warnings));
		$this->assertTrue($fw->ok(), 'une ligne au prix de base est refusée : '.implode(', ', array_map(fn($fail) => $fail[1], $fw->get())));

		ContractProductLib::create($eContractProduct);

		$this->assertEquals(2.0, $this->getLineNumber($eContract), 'la ligne au prix de base n\'est pas écrite en base');

		// Le champ absent, et non pas vide : c'est le même élément vide qui arrive à l'étape, et la
		// table des lignes poste ainsi dès qu'aucun catalogue n'est choisi.
		$warnings = [];

		set_error_handler(function(int $level, string $message) use (&$warnings) {

			$warnings[] = $message;

			return TRUE;

		});

		$fw = new \FailWatch();

		$eProductOther = $this->product();

		$eContractProductOther = new ContractProduct([
			'contract' => $eContract,
			'cProductSellable' => ContractProductLib::getSellableProductsByContract($eContract),
			'ccOfferAvailable' => ContractProductLib::getOffersByContract($eContract),
			'productsPosted' => [$eProductOther['id']]
		]);

		try {
			$eContractProductOther->build(ContractProductLib::getPropertiesCreate(), [
				'product' => $eProductOther['id'],
				'number' => 3
			]);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'un champ catalogue absent laisse passer un avertissement PHP : '.implode(' · ', $warnings));
		$this->assertTrue($fw->ok(), 'une ligne sans champ catalogue est refusée : '.implode(', ', array_map(fn($fail) => $fail[1], $fw->get())));

	}

	/**
	 * Une ligne de contrat retient son produit, au même titre qu'une vente ou une offre.
	 *
	 * `ProductLib::delete()` choisit entre le passage en `DELETED` et la suppression dure en
	 * énumérant les tables qui désignent le produit. `amapContractProduct.product` n'est pas nullable
	 * et ne passe par aucune offre, donc une ligne au prix de base n'est vue par aucun autre terme de
	 * cet aiguillage : sans le sien, le produit part pour de bon et la ligne désigne une ligne
	 * absente, que `ContractProductLib::applyPrices()` lit ensuite comme un délégué vide.
	 *
	 * Le contrôle vit ici et non dans `product/` parce que c'est l'intégrité de ce package qu'il
	 * garde : le terme ajouté est un point d'entrée de l'AMAP dans un Lib qui ne la connaît pas.
	 */
	public function testProductHeldByLineIsNotHardDeleted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eProduct = $this->product();

		// Sans catalogue : c'est le cas que le reste de l'aiguillage ne couvre pas, une ligne avec
		// catalogue s'appuyant sur une offre, que `\catalog\Offer` retient déjà.
		$eContractProduct = new ContractProduct([
			'contract' => $eContract,
			'product' => $eProduct,
			'catalog' => new \catalog\Catalog(),
			'number' => 1
		]);

		ContractProductLib::create($eContractProduct);

		$fw = new \FailWatch();

		// Le produit est une ligne du producteur, qui le lit et le supprime
		$this->inStructure($this->getStructure($this->structureFirst), fn() => \product\ProductLib::delete(
			\product\Product::model()
				->select(\product\Product::getSelection())
				->whereId($eProduct['id'])
				->get()
		));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('suppression refusée : '.json_encode($fw->get())));

		$eProductRead = \product\Product::model()
			->select(['id', 'status'])
			->whereId($eProduct['id'])
			->get();

		$this->assertTrue(
			$eProductRead->notEmpty(),
			'le produit d\'une ligne de contrat a été supprimé pour de bon : la ligne désigne désormais une ligne absente'
		);

		$this->assertEquals(
			\product\Product::DELETED,
			$eProductRead['status'],
			'le produit retenu par une ligne de contrat n\'est pas passé en DELETED'
		);

		$this->assertEquals(
			1,
			ContractProduct::model()->whereContract($eContract)->count(),
			'la ligne de contrat n\'a pas survécu à la suppression de son produit'
		);

	}

	/**
	 * Dupliquer un contrat archivé rend un brouillon qui porte les mêmes lignes, et laisse la source
	 * telle qu'elle était.
	 *
	 * Le contrat est archivé parce que c'est le cas principal du geste, celui que la roue crantée
	 * offre pour reconduire la saison passée : `acceptWrite()` refuse un archivé, donc la paire de la
	 * route est `canWrite` sur la source et `acceptCreate` sur la copie, et un test sur un brouillon
	 * ne l'aurait pas éprouvé.
	 */
	public function testDuplicateCopiesTheLinesAndLeavesTheSourceAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eCatalog = $this->ownCatalog($eShop);

		$eProductFirst = $this->product();
		$eProductSecond = $this->product();

		$this->offer($eCatalog, $eProductFirst);
		$this->offer($eCatalog, $eProductSecond);

		$this->line($eContract, $eProductFirst, $eCatalog);
		$this->line($eContract, $eProductSecond, new \catalog\Catalog());

		// L'archivage n'écrit qu'un contrat publié.
		$this->open($eContract);

		ContractLib::archive($eContract);

		$fw = new \FailWatch();

		// Le compte que `doDuplicate` pose avant de construire la copie (`Contract::startAt.heldDates`).
		$eContract['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContract['producer']);

		$eContractCopy = ContractLib::duplicate($eContract, NULL, ['startAt' => $eContract['startAt'], 'endAt' => $eContract['endAt']]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('la duplication est refusée : '.json_encode($fw->get())));

		$this->assertTrue($eContractCopy->is($eContract) === FALSE, 'la duplication a rendu le contrat d\'origine au lieu d\'une copie');

		$eContractCopyRead = Contract::model()
			->select(['id', 'name', 'status', 'producer', 'startAt', 'endAt', 'profile'])
			->whereId($eContractCopy['id'])
			->get();

		$this->assertTrue($eContractCopyRead->notEmpty(), 'la copie n\'est pas en base');
		$this->assertEquals(Contract::DRAFT, $eContractCopyRead['status'], 'la copie d\'un contrat archivé n\'est pas un brouillon');
		$this->assertEquals($eProducer['id'], $eContractCopyRead['producer']['id'], 'la copie n\'est pas rattachée à l\'AMAP de sa source');
		$this->assertEquals($eContract['name'], $eContractCopyRead['name'], 'la copie ne reprend pas le nom de sa source');
		$this->assertEquals($eContract['profile'], $eContractCopyRead['profile'], 'la copie ne reprend pas la formule de sa source');

		$this->assertEquals(2, $this->countLines($eContractCopy), 'la copie ne porte pas les deux lignes de sa source');

		// Lues par produit : une ligne sans catalogue est le cas que la copie pourrait perdre sans que
		// le compte le dise. Le catalogue absent se note par un mot et non par NULL, qu'un `??` de
		// lecture confondrait avec la clé manquante.
		$catalogs = [];

		foreach(ContractProductLib::getByContract($eContractCopy) as $eContractProduct) {
			$catalogs[$eContractProduct['product']['id']] = $eContractProduct['catalog']->empty() ? 'aucun' : $eContractProduct['catalog']['id'];
		}

		$this->assertEquals($eCatalog['id'], $catalogs[$eProductFirst['id']] ?? 'absente', 'la ligne copiée a perdu son catalogue');
		$this->assertEquals('aucun', $catalogs[$eProductSecond['id']] ?? 'absente', 'la ligne copiée sans catalogue en a reçu un');

		$eContractSourceRead = Contract::model()
			->select(['id', 'status'])
			->whereId($eContract['id'])
			->get();

		$this->assertEquals(Contract::ARCHIVED, $eContractSourceRead['status'], 'la source a changé d\'état pendant la duplication');
		$this->assertEquals(2, $this->countLines($eContract), 'la source n\'a plus ses deux lignes après la duplication');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/**
	 * Créer le produit depuis le panneau écrit les deux lignes, ou n'en écrit aucune.
	 *
	 * Ce que seul l'ordre des écritures décide : le refus de la ligne est jugé **avant** la
	 * transaction, donc il ne laisse pas le produit derrière lui. L'ordre inverse abandonnerait au
	 * catalogue de la structure un produit que personne n'a demandé, qu'aucun écran ne rattache au
	 * geste qui l'a créé, et que le producteur retrouverait dans sa liste sans savoir d'où il vient.
	 */
	public function testCreatingAProductFromThePanelWritesBothOrNeither(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$name = 'zzTest produit sur place '.uniqid();

		$fw = new \FailWatch();

		ContractProductLib::createFromNewProduct($eContract, [
			'name' => $name,
			'profile' => \product\Product::FOOD,
			'unit' => '',
			'privatePrice' => '4.2',
			'number' => '2'
		]);

		$this->assertTrue($fw->ok(), 'la création depuis le panneau est refusée : '.json_encode($fw->get()));

		$eProduct = $this->getProductByName($eStructureProducer, $name);

		$this->assertTrue($eProduct->notEmpty(), 'le produit créé depuis le panneau n\'est pas en base');
		$this->assertEquals(4.2, (float)$eProduct['privatePrice'], 'le produit créé ne porte pas le prix du panneau');
		$this->assertEquals(\product\Product::ACTIVE, $eProduct['status'], 'le produit créé depuis le panneau n\'est pas actif');
		$this->assertEquals(1, $this->countLines($eContract), 'la ligne du produit créé n\'est pas au contrat');

		$nameRefused = 'zzTest produit refusé '.uniqid();

		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			ContractProductLib::createFromNewProduct($eContract, [
				'name' => $nameRefused,
				'profile' => \product\Product::FOOD,
				'unit' => '',
				'privatePrice' => '4.2',
				'number' => '-3'
			]);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'une quantité négative passe le panneau');
		$this->assertEquals(1, $this->countLines($eContract), 'la ligne refusée a tout de même été écrite');
		$this->assertTrue($this->getProductByName($eStructureProducer, $nameRefused)->empty(), 'le produit reste au catalogue de la structure alors que sa ligne est refusée');

	}

	/**
	 * Chez un producteur assujetti, le panneau demande le taux de TVA du produit neuf et l'écrit : un
	 * produit sans taux ne se vendrait pas (`Product::acceptVatRate()`). Il part du taux par défaut de
	 * la structure, comme à la création d'un produit.
	 */
	public function testCreatingAProductFromThePanelWritesItsVatRate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		// Le taux par défaut et la configuration sont des lignes du producteur, qui les lit
		$this->assertEquals($this->inStructure($eStructureProducer, fn() => \product\ProductLib::getDefaultVat($eStructureProducer)) ?? \product\ProductSetting::VAT_UNKNOWN, ContractProductLib::getNewProduct($eContract)['vat'], 'le produit neuf ne part pas du taux par défaut de la structure');

		// `conf()` rend l'instance partagée du processus : elle se remet en place pour les cas suivants
		$hasVat = $this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat']);
		$eStructureProducer->conf()['hasVat'] = TRUE;

		try {

			$vat = array_search(20, \product\ProductSetting::getVatRates($eStructureProducer), TRUE);
			$name = 'zzTest produit taxé '.uniqid();

			$fw = new \FailWatch();

			ContractProductLib::createFromNewProduct($eContract, [
				'name' => $name,
				'profile' => \product\Product::FOOD,
				'unit' => '',
				'privatePrice' => '4.2',
				'vat' => (string)$vat,
				'number' => '1'
			]);

			$this->assertTrue($fw->ok(), 'la création depuis le panneau est refusée : '.json_encode($fw->get()));

			$eProduct = $this->getProductByName($eStructureProducer, $name);

			$this->assertDiffer(ContractProductLib::getNewProduct($eContract)['vat'], $vat, 'témoin : le taux posté est celui que le produit neuf porterait sans lui');
			$this->assertEquals($vat, $eProduct['vat'], 'le produit créé ne porte pas le taux posté');

		} finally {
			$this->inStructure($eStructureProducer, fn() => $eStructureProducer->conf()['hasVat'] = $hasVat);
		}

	}

	/**
	 * Côté collectif, le disque de la fiche d'un contrat ramène à la liste des contrats du producteur,
	 * et la période se lit aux distributions tenues. L'absence du fil, que posait la vue et non
	 * `getHeader()`, se lit sur la page rendue (`ContractAmapSide`).
	 */
	public function testTheAmapSideHeaderGoesBackToTheContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eProducer['amap'] = $this->getStructure($this->amap);
		$eContract['cContractProduct'] = new \Collection();
		$eContract['hasRenewSources'] = FALSE;
		$eContract['eCampaign'] = new \selling\Campaign();
		$eContract['invoicePeriods'] = [];
		$eContract['invoiceMixed'] = 0;

		// La période se lit de la première à la dernière distribution tenue, pas aux bornes saisies.
		$eContract['cDistribution'] = new \Collection([
			1 => new Distribution(['shopDate' => new \shop\Date(['deliveryDate' => $this->day(37)])]),
			2 => new Distribution(['shopDate' => new \shop\Date(['deliveryDate' => $this->day(113)])])
		]);

		$eStructureAmap = $this->getStructure($this->amap);

		$head = new ContractUi()->getHeader($eStructureAmap, $eProducer, $eContract, Contract::AMAP);

		$this->assertTrue(str_contains($head, 'href="'.ContractUi::url($eStructureAmap, $eProducer).'"'), 'le disque de retour ne ramène plus à la liste des contrats du producteur');
		$this->assertEquals(ContractUi::getPeriod(new Contract(['startAt' => $this->day(37), 'endAt' => $this->day(113)])), ContractUi::getPeriodDistributed($eContract), 'la période ne se lit pas aux distributions tenues');

		$eContract['cDistribution'] = new \Collection();

		$this->assertEquals(ContractUi::getPeriod($eContract), ContractUi::getPeriodDistributed($eContract), 'sans distribution tenue, la période ne se lit plus aux bornes saisies');

	}

	/** Un rattachement actif de la structure passée, sur l'AMAP du décor. */
	private function link(int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/** Le calendrier du producteur aligné sur les dates passées, parmi les désignables. */
	private function hold(Producer $eProducer, \Collection $cDistributionDesignable, Distribution ...$distributionsHeld): void {

		$cDistribution = new \Collection();

		foreach($distributionsHeld as $eDistribution) {
			$cDistribution[$eDistribution['id']] = $eDistribution;
		}

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionDesignable, $cDistribution);

	}

	/** Un contrat brouillon, relu avec la sélection que les portes et les Lib attendent. */
	private function contract(Producer $eProducer, string $startAt, string $endAt, string $profile = Contract::SEASON_BASKET): Contract {

		// Un contrat ne s'ouvre que chez qui tient une date : le producteur qui n'en tient encore aucune
		// en reçoit une, loin de la période passée (`holdDate()`).
		if(DistributionHolderLib::countUpcomingByProducer($eProducer) === 0) {
			$this->holdDate($eProducer);
		}

		// Le compte que la page pose avant de construire (`Contract::startAt.heldDates`), sur une copie :
		// le rattachement de l'appelant ne garde pas un compte que ses dates peuvent démentir ensuite.
		$eProducer = clone $eProducer;
		$eProducer['holds'] = DistributionHolderLib::countUpcomingByProducer($eProducer);

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest contrat '.uniqid(),
			'profile' => $profile,
			'startAt' => $startAt,
			'endAt' => $endAt,
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('contrat refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		// Le moyen que le producteur coche à la marche Règlement, et sans lequel un contrat réglé à
		// chaque distribution ne se publie pas (`Contract::getPublishRefusals()`). Écrit sans
		// `build()`, comme le fait `SubscriptionFixtureTest::contract()` : ce décor éprouve la
		// publication, et l'étape qui juge les moyens a son propre test dans `ContractSettingsFormTest`. Le moyen
		// se lit chez le producteur, sous sa structure.
		$eContract['paymentMethods'] = [$this->inStructure($eProducer['producer'], fn() => \payment\MethodLib::getByFqn($eProducer['producer'], \payment\MethodLib::CASH))['id']];
		Contract::model()->select(['paymentMethods'])->update($eContract);

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

	/** Une ligne de contrat sur le couple produit et catalogue. */
	private function line(Contract $eContract, \product\Product $eProduct, \catalog\Catalog $eCatalog): ContractProduct {

		$eContractProduct = new ContractProduct([
			'contract' => $eContract,
			'product' => $eProduct,
			'catalog' => $eCatalog,
			'number' => 1
		]);

		ContractProductLib::create($eContractProduct);

		return $eContractProduct;

	}

	/**
	 * L'offre qui rend le couple produit et catalogue vendable : sans elle, l'étape `attached` refuse
	 * la ligne et le témoin du contrôle suivant ne viserait plus rien.
	 */
	private function offer(\catalog\Catalog $eCatalog, \product\Product $eProduct): \catalog\Offer {

		// L'élément se construit à la main pour la même raison que le produit : `getPropertiesCreate()`
		// rend une closure qui dépend du contenant, et ce décor n'éprouve rien de l'offre.
		$eOffer = new \catalog\Offer([
			'structure' => $this->getStructure($this->structureFirst),
			'type' => \catalog\Offer::PRIVATE,
			'shop' => new \shop\Shop(),
			'date' => new \shop\Date(),
			'catalog' => $eCatalog,
			'product' => $eProduct,
			'variantOf' => new \catalog\Offer(),
			'packaging' => NULL,
			'promotion' => \catalog\Offer::NONE,
			'priceSource' => \catalog\Offer::PRODUCT,
			'price' => $eProduct['privatePrice'],
			'priceInitial' => NULL,
			'priceSteps' => [],
			'status' => \catalog\Offer::ACTIVE
		]);

		// L'offre est une ligne du producteur, qui l'écrit
		$this->inStructure($eOffer['structure'], fn() => \catalog\OfferLib::create($eOffer));

		return $eOffer;

	}

	/** Un catalogue de la structure productrice, sans rayon ni date : c'est la publication qui l'ouvre. */
	private function ownCatalog(\shop\Shop $eShop): \catalog\Catalog {

		$eCatalog = new \catalog\Catalog(['structure' => $this->getStructure($this->structureFirst)]);

		$fw = new \FailWatch();

		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
			'name' => 'zzTest contrat '.uniqid(),
			'type' => $eShop['type'],
			'availability' => \catalog\Catalog::CUSTOM
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('catalogue refusé : '.json_encode($fw->get())));

		// Le catalogue est une ligne du producteur, qui l'écrit
		$this->inStructure($eCatalog['structure'], fn() => \catalog\CatalogLib::create($eCatalog));

		return $eCatalog;

	}

	/** Un produit de la structure productrice du décor. */
	private function product(): \product\Product {

		// L'élément se construit à la main et non par `build()` : `ProductLib::getPropertiesCreate()`
		// rend une closure qui dépend du profil, et ce décor n'éprouve rien du produit.
		$eProduct = new \product\Product([
			'structure' => $this->getStructure($this->structureFirst),
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::FOOD,
			'distribution' => \product\Product::PRODUCTION,
			'name' => 'zzTest produit '.uniqid(),
			'unit' => NULL,
			'plant' => NULL,
			'variety' => NULL,
			// `vat` est l'indice du taux, pas le taux : 2 vaut 5,5 % en France
			// (`ProductSetting::getVatRates()`).
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'duplicateOf' => new \product\Product(),
			'private' => TRUE,
			'privatePrice' => 3.5,
			'pro' => FALSE,
			'proPrice' => NULL
		]);

		$fw = new \FailWatch();

		// Le produit est une ligne du producteur, qui l'écrit
		$this->inStructure($eProduct['structure'], fn() => \product\ProductLib::create($eProduct));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('produit refusé : '.json_encode($fw->get())));

		return $eProduct;

	}

	/** L'ouverture d'un contrat sans passer par `publish()`, qui poserait aussi les rayons. */
	private function open(Contract $eContract): void {

		$eContract['status'] = Contract::OPEN;

		ContractLib::update($eContract, ['status']);

	}

	private function movePeriod(Contract $eContract, string $startAt, string $endAt): void {

		$eContract['startAt'] = $startAt;
		$eContract['endAt'] = $endAt;

		ContractLib::update($eContract, ['startAt', 'endAt']);

	}

	/** La distribution à ce rang : la collection est indexée par identifiant, pas par position. */
	private function nth(\Collection $cDistribution, int $position): Distribution {

		$rank = 0;

		foreach($cDistribution as $eDistribution) {

			if($rank === $position) {
				return $eDistribution;
			}

			$rank++;

		}

		return new Distribution();

	}

	private function day(int $days): string {
		return new \DateTimeImmutable(\Clock::date())->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
	}

	private function getDeliveryDate(Distribution $eDistribution): string {

		return \shop\Date::model()
			->select('deliveryDate')
			->whereId($eDistribution['shopDate'])
			->get()['deliveryDate'];

	}

	/** Le produit de la structure qui porte ce nom, relu en base, vide si le catalogue ne l'a pas. */
	private function getProductByName(\structure\Structure $eStructure, string $name): \product\Product {

		return \product\Product::model()
			->select(['name', 'status', 'privatePrice', 'profile', 'vat'])
			->whereStructure($eStructure)
			->whereName($name)
			->get();

	}

	private function countLines(Contract $eContract): int {

		return ContractProduct::model()->whereContract($eContract)->count();

	}

	/** La quantité de l'unique ligne du contrat, relue en base. */
	private function getLineNumber(Contract $eContract): ?float {

		$eContractProduct = ContractProduct::model()
			->select('number')
			->whereContract($eContract)
			->get();

		return $eContractProduct->notEmpty() ? (float)$eContractProduct['number'] : NULL;

	}

	private function countRanges(\shop\Shop $eShop, \catalog\Catalog $eCatalog): int {

		return \shop\Range::model()
			->whereShop($eShop)
			->whereCatalog($eCatalog)
			->count();

	}

	private function hasCatalogOnDate(Distribution $eDistribution, \catalog\Catalog $eCatalog): bool {

		$catalogs = \shop\Date::model()
			->select('catalogs')
			->whereId($eDistribution['shopDate'])
			->get()['catalogs'];

		return in_array($eCatalog['id'], $catalogs ?? [], TRUE);

	}

	private function countShares(\shop\Shop $eShop, int $structure): int {

		return \shop\Share::model()
			->whereShop($eShop)
			->whereStructure($structure)
			->count();

	}

	/**
	 * Les réglages d'un contrat proposent les moyens de règlement du producteur, que l'AMAP ouverte lit chez lui : un
	 * moyen qu'il a créé y figure.
	 */
	public function testSettingsOfferTheProducerPaymentMethods(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eContract = $this->contract($eProducer, $this->day(30), $this->day(120));

		$eMethod = new \payment\Method([
			'structure' => $eProducer['producer'],
			'fqn' => NULL,
			'name' => 'Chèque du producteur '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE
		]);

		// Sans build() : il demanderait un nom, ici unique, le cas ne lisant que la présence du moyen
		$this->inStructure($eProducer['producer'], fn() => \payment\MethodLib::create($eMethod));

		ContractLib::prepareSettings($eContract);

		$this->assertTrue($eContract['cPaymentMethodAvailable']->offsetExists($eMethod['id']), 'les réglages du contrat ne proposent pas un moyen de règlement du producteur');

	}

}
?>
