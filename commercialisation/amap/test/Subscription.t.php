<?php
namespace amap;

/**
 * L'engagement d'un adhérent sur un contrat : sa période, son minimum, sa signature, sa résiliation,
 * et les deux bornes que le droit ne peut pas poser.
 *
 * Ce qui s'y prouve :
 * 1. la période d'une souscription se **dérive** du contrat et du prorata : un contrat déjà commencé
 *    resserre à aujourd'hui en `PRORATA`, garde sa période entière en `DENIED`, et c'est alors la
 *    liste des contrats souscriptibles qui l'écarte. Un contrat à venir garde sa période dans les
 *    deux cas, le prorata n'ayant rien à resserrer ;
 * 2. le minimum de dates d'une saison, ce qui reste moins le maximum d'absences, est borné par ce
 *    qui reste à prendre, et le refus porte sur le cardinal de la liste et non sur une date. Sans la
 *    borne, un adhérent tardif ne pourrait jamais souscrire, le formulaire refusant une liste
 *    impossible à remplir ;
 * 3. la création sème une ligne `KEPT` par date retenue, et aucune pour une date décochée (R26,
 *    piste B : choisir ses dates, c'est choisir ce qu'on achète). La signature n'y ajoute rien : un
 *    élément relu **avant** la première signature, donc encore brouillon en mémoire, passe la garde
 *    d'état et ne doit rien ajouter. C'est le double clic, et c'est le seul chemin qui atteint le
 *    `whereStatus(DRAFT)` de l'écriture ;
 * 4. la résiliation sort les dates au-delà de la dernière prise et laisse les livrées (R-22), et la
 *    période raccourcie et les dates retirées partent ensemble ;
 * 5. un adhérent n'engage que lui-même : la liste réduite du Lib le refuse, là où `canCreate()` ne
 *    le peut pas, le POST n'arrivant qu'à `build()`. Le producteur, lui, engage tout le collectif ;
 * 6. les deux cases de l'engagement sont exigées **à la signature**, et à elle seule. Le schéma d'un
 *    `bool` accueille ses deux valeurs, donc rien ne distinguait une case cochée d'une case laissée
 *    vide : les deux messages de refus existaient dans `Alert.u.php` et aucune règle ne les levait.
 *    Un brouillon se crée sans elles, et le refus ne laisse derrière lui ni signature ni case ;
 * 7. la fusion de deux fiches clients suit les trois colonnes, et le second adhérent retombe à vide
 *    quand les deux fiches fusionnées se rejoignent sur la même souscription ;
 * 8. une distribution qui disparaît emporte les lignes engagées sur elle **et** délie celles qui y
 *    avaient reporté leur quantité (R-30) : un report resterait autrement pointé sur une date qui
 *    n'existe plus ;
 * 9. les chiffres des deux écrans de lecture comptent les dates retenues de part et d'autre
 *    d'aujourd'hui, et le dénominateur des absences suit la souscription : sur une saison, le
 *    maximum du contrat moins les dates qu'elle a laissées en signant, sans passer sous zéro ;
 * 10. un contrat publié qui ne se souscrit plus dit laquelle des trois raisons l'arrête, et il reste
 *    lisible par les adhérents du collectif, là où un brouillon et un contrat d'ailleurs restent
 *    introuvables ;
 * 11. seul le bureau ajoute un adhérent, la complétion n'a donc plus de ligne « créer », et la fiche
 *    que le bureau fait naître entre aussitôt dans les listes que `prepareCreate()` réduit ;
 * 12. inscrire appartient au producteur qui gère et au référent qu'il a désigné (R-62), et le délai
 *    de gestion après la clôture suit ce même droit ;
 * 13. un adhérent sans compte ni adresse ne se voit fabriquer qu'une seule fiche chez le producteur,
 *    quel que soit le nombre de fois qu'il souscrit ;
 * 14. le compteur des dates ne se colle au bas de la fenêtre qu'à partir de sept blocs de mois ;
 * 15. le montant lit le régime d'absence du contrat : un report garde le panier dû, une déduction le
 *    retire ;
 * 16. un foyer accepté par le formulaire souscrit à un contrat de collectif qui exige l'adhésion.
 *
 * Décor : `SubscriptionFixtureTest`, qui pose la saison tenue, le contrat ouvert qui la couvre et sa
 * formule dans la transaction de chaque méthode.
 *
 * Lancement : dev/test package=amap file=Subscription
 */
class SubscriptionTest extends SubscriptionFixtureTest {

	public function testPeriodIsDerivedAndOnlyProrataNarrowsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		// Le point de retrait fait partie du décor de la liste des souscriptibles, pas de son sujet :
		// un contrat qu'aucun point actif ne sert en sort avant même qu'on lui demande sa période, et
		// les quatre contrats d'ici n'en cochent aucun, donc ils prennent le calendrier du collectif.
		$this->point($this->getStructure($this->amap));

		$eProducer = $this->link($this->structureFirst);

		$eContractProrata = $this->contract($eProducer, $this->day(30), $this->day(120));
		$eContractDenied = $this->contract($eProducer, $this->day(30), $this->day(120));
		$eContractFuture = $this->contract($eProducer, $this->day(30), $this->day(120));
		$eContractOrder = $this->contract($eProducer, $this->day(30), $this->day(120));

		$this->tune($eContractProrata, ['subscriptionLate' => Contract::PRORATA]);
		$this->tune($eContractDenied, ['subscriptionLate' => Contract::DENIED]);
		$this->tune($eContractFuture, ['subscriptionLate' => Contract::PRORATA]);
		$this->tune($eContractOrder, ['profile' => Contract::ORDER_BY_DATE]);

		$this->movePeriod($eContractProrata, $this->day(-14), $this->day(40));
		$this->movePeriod($eContractDenied, $this->day(-14), $this->day(40));

		$this->open($eContractProrata);
		$this->open($eContractDenied);
		$this->open($eContractFuture);
		$this->open($eContractOrder);

		$this->assertEquals(
			\Clock::date(),
			SubscriptionLib::getNew($eContractProrata)['startAt'],
			'le prorata ne resserre pas la période au jour de la souscription'
		);

		$this->assertEquals(
			$eContractDenied['startAt'],
			SubscriptionLib::getNew($eContractDenied)['startAt'],
			'un contrat qui refuse la souscription tardive voit pourtant sa période resserrée'
		);

		$this->assertEquals(
			$eContractFuture['startAt'],
			SubscriptionLib::getNew($eContractFuture)['startAt'],
			'le prorata resserre un contrat qui n\'a pas commencé, où il n\'a rien à resserrer'
		);

		$subscribable = SubscriptionLib::getSubscribableByAmap($this->getStructure($this->amap))->getIds();

		$this->assertTrue(in_array($eContractProrata['id'], $subscribable, TRUE), 'un contrat commencé au prorata sort des contrats souscriptibles');
		$this->assertTrue(in_array($eContractFuture['id'], $subscribable, TRUE), 'un contrat à venir sort des contrats souscriptibles');
		$this->assertFalse(in_array($eContractDenied['id'], $subscribable, TRUE), 'B-7 : un contrat commencé qui refuse la souscription tardive reste souscriptible');
		$this->assertTrue(in_array($eContractOrder['id'], $subscribable, TRUE), 'un contrat « commande par date » ouvert sort des contrats souscriptibles');

	}

	public function testMinimumRefusesLessThanTheContractAsks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		if($cDistribution->count() < 6) {
			$this->assertFail('la saison n\'a pas assez de distributions pour éprouver le minimum');
			return;
		}

		$this->tune($eContract, ['absencesMax' => $cDistribution->count() - 5]);

		$eSubscription = $this->late($eStructureAmap, $eContract, $cDistribution, $cDistribution->count());

		$this->assertEquals(
			5,
			SubscriptionLib::getDistributionsKeptMin($eContract, SubscriptionLib::getRemaining($eSubscription)),
			'le minimum d\'une souscription sur toute la période n\'est pas celui du contrat'
		);

		$fw = new \FailWatch();

		SubscriptionLib::prepareKept($eSubscription, ['kept' => []]);

		// Le contrat du décor reporte ses absences : le refus compte des absences (`kept.absencesMax`).
		$this->assertTrue($fw->has('Subscription::kept.absencesMax'), 'une souscription sans aucune date retenue passe le minimum du contrat');

	}

	public function testMinimumIsBoundedByWhatIsLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		if($cDistribution->count() < 6) {
			$this->assertFail('la saison n\'a pas assez de distributions pour éprouver le minimum');
			return;
		}

		// Aucune absence permise : le contrat demande toutes ses dates, qu'un adhérent tardif n'a plus.
		$this->tune($eContract, ['absencesMax' => 0]);

		$eSubscription = $this->late($eStructureAmap, $eContract, $cDistribution, 3);

		$cDistributionRemaining = SubscriptionLib::getRemaining($eSubscription);

		$this->assertEquals(3, $cDistributionRemaining->count(), 'la période resserrée ne laisse pas les trois dernières distributions');

		$this->assertEquals(
			3,
			SubscriptionLib::getDistributionsKeptMin($eContract, $cDistributionRemaining),
			'le minimum n\'est pas borné par ce qui reste : un adhérent tardif ne pourrait jamais souscrire'
		);

		$remaining = $cDistributionRemaining->getIds();

		$fw = new \FailWatch();

		SubscriptionLib::prepareKept($eSubscription, ['kept' => [$remaining[0], $remaining[1]]]);

		$this->assertTrue($fw->has('Subscription::kept.absencesMax'), 'deux dates sous un minimum de trois ne sont pas refusées');

	}

	public function testMinimumIsReachedByWhatIsLeftInFull(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		if($cDistribution->count() < 6) {
			$this->assertFail('la saison n\'a pas assez de distributions pour éprouver le minimum');
			return;
		}

		// Aucune absence permise : le contrat demande toutes ses dates, qu'un adhérent tardif n'a plus.
		$this->tune($eContract, ['absencesMax' => 0]);

		$eSubscription = $this->late($eStructureAmap, $eContract, $cDistribution, 3);

		$remaining = SubscriptionLib::getRemaining($eSubscription)->getIds();

		$fw = new \FailWatch();

		SubscriptionLib::prepareKept($eSubscription, ['kept' => $remaining]);

		$this->assertFalse($fw->has('Subscription::dates.minimum'), 'les trois dates qui restent sont refusées par un minimum qu\'elles atteignent');
		$this->assertEquals(3, $eSubscription['cDistributionKept']->count(), 'les dates retenues ne sont pas celles qui ont été postées');

	}

	public function testSignSowsEachDateOnceAndOnlyOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Camille');

		$dates = $cDistribution->getIds();
		$unchecked = array_pop($dates);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $dates));

		SubscriptionLib::sign($eSubscription, $this->consent());

		$counts = SubscriptionDistributionLib::countBySubscription($eSubscription);

		$this->assertEquals(count($dates), $counts[SubscriptionDistribution::KEPT], 'les dates retenues ne sont pas semées');
		$this->assertEquals(0, $counts[SubscriptionDistribution::ABSENT], 'R26 : la date décochée est semée en absence, alors qu\'elle n\'est pas prise');

		$this->assertEquals(
			0,
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->whereDistribution($unchecked)->count(),
			'R26 : la date que la souscription a laissée porte une ligne'
		);

		$eSubscriptionSigned = Subscription::model()->select(['status', 'signedAt'])->whereId($eSubscription['id'])->get();

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionSigned['status'], 'la souscription signée n\'est pas signée en base');

		// Le second clic : la page relit la souscription et la signe de nouveau. C'est le chemin que le
		// produit emprunte, et la garde d'état du Lib est ce qui l'arrête.
		$eSubscriptionAgain = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::sign($eSubscriptionAgain, $this->consent());

		$this->assertEquals(
			count($dates),
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(),
			'une seconde signature a touché les dates, que seule la création écrit'
		);

		$this->assertEquals(
			$eSubscriptionSigned['signedAt'],
			Subscription::model()->select('signedAt')->whereId($eSubscription['id'])->get()['signedAt'],
			'une seconde signature réécrit l\'instant de la première'
		);

		// Relue comme les deux pages la lisent : `build()` a remplacé le contrat par un élément qui ne
		// porte que son identifiant, et `fillAmounts()` y lit le régime d'absence.
		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		$cSubscription = new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]);

		SubscriptionDistributionLib::fillSubscriptions($cSubscription);

		$this->assertEquals(count($dates), $eSubscriptionRead['kept'], 'les chiffres de l\'écran ne comptent pas les dates retenues');
		$this->assertEquals(0, $eSubscriptionRead['absent'], 'R26 : les chiffres de l\'écran comptent la date décochée comme une absence');

		$this->assertEquals(1, SubscriptionLib::countByContract($eContract), 'le compteur de l\'onglet ne compte pas la souscription du contrat');

	}

	/**
	 * Un brouillon garde les dates qu'on lui a données.
	 *
	 * C'est le fait que le lot a redressé : le semis a quitté la signature pour la création, et trois
	 * écrans qui se contredisaient disent maintenant la même chose. Avant, la liste du contrat lisait
	 * la base et écrivait « 0 », la fiche recalculait et annonçait tout le restant, et la signature
	 * rendait à l'engagement les dates que son auteur avait décochées.
	 */
	public function testTheDraftCarriesTheDatesItWasGiven(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$total = $cDistribution->count();
		$dates = $cDistribution->getIds();

		// Une date décochée, et c'est elle qui prouve tout : un brouillon qui les prendrait toutes ne
		// distinguerait pas « les dates qu'on lui a données » de « tout ce que sa période propose ».
		$kept = array_slice($dates, 0, $total - 1);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Gaëlle'), $eProduct, $ePoint, $kept));

		$this->assertEquals(
			$total - 1,
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(),
			'R26 : le brouillon ne porte pas exactement une ligne par date retenue'
		);

		$counts = SubscriptionDistributionLib::countBySubscription($eSubscription);

		$this->assertEquals($total - 1, $counts[SubscriptionDistribution::KEPT], 'le brouillon n\'a pas retenu les dates cochées');
		$this->assertEquals(0, $counts[SubscriptionDistribution::ABSENT], 'R26 : la date décochée entre en absence, alors qu\'elle n\'est pas prise');

		// Ce que la liste du contrat écrit, lu comme elle le lit.
		$cSubscription = new \Collection([$eSubscription['id'] => SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())]);

		SubscriptionDistributionLib::fillSubscriptions($cSubscription);

		$this->assertEquals($total - 1, $cSubscription[$eSubscription['id']]['kept'], 'la liste du contrat écrit encore zéro sur un brouillon');

		// L'engagement figé avant la signature, date par date : c'est cette table-là que la signature
		// ne doit pas refaire.
		$before = $this->statuses($eSubscription);

		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertEquals($before, $this->statuses($eSubscription), 'la signature a réécrit les dates du brouillon au lieu de le prendre tel qu\'il est');

		$this->assertEquals(Subscription::SIGNED, $eSubscription['status'], 'la signature ne change pas l\'état');
		$this->assertTrue($eSubscription['signedAt'] !== NULL, 'la signature ne date pas l\'engagement');

	}

	/**
	 * Un brouillon n'engage personne, donc aucune lecture « par date » ne le compte : ni celle qui
	 * dira qui vient à une distribution, ni celle qui compte les livrées.
	 *
	 * Les deux sens sont éprouvés. Un contrôle qui ne trouve rien ne prouve rien tant qu'on n'a pas
	 * montré qu'il sait trouver : la même lecture, sur la même souscription, la ramène dès qu'elle
	 * est signée.
	 */
	public function testADraftWeighsNothingOnAnyDateReading(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eDistribution = $this->nth($cDistribution, 1);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Gaultier'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertFalse(
			$this->subscribes($eDistribution, $eSubscription),
			'un brouillon entre dans la liste de ceux qui viennent à cette date, alors que l\'écran promet qu\'il n\'engendre aucune vente'
		);

		// Une date déjà passée sur un brouillon : c'est le cas qui fermerait « Changer de formule » et
		// ferait écrire « 1 livrée » sur une fiche qui n'a rien reçu.
		$this->backdate($this->nth($cDistribution, 0), 5);

		$countsByDeliveryDate = SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscription, SubscriptionDistributionLib::getBySubscription($eSubscription));

		$this->assertEquals(0, $countsByDeliveryDate['delivered'], 'une date passée compte comme livrée sur un brouillon, qui n\'engendre pourtant aucune vente');
		$this->assertEquals($cDistribution->count(), $countsByDeliveryDate['upcoming'], 'les dates d\'un brouillon ne sont pas toutes à venir');

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->assertTrue(
			$eSubscriptionRead->acceptUpdateProduct(),
			'une date passée ferme le changement de formule sur un brouillon, que rien n\'a encore engagé'
		);

		// L'autre sens : signée, la même souscription se retrouve partout où le brouillon était absent.
		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertTrue(
			$this->subscribes($eDistribution, $eSubscription),
			'la lecture par date ne retrouve pas une souscription signée : sa borne rend zéro et le silence précédent ne prouvait rien'
		);

		$eSubscriptionSigned = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		// La date passée avant la signature n'entre pas dans la souscription (`SubscriptionLib::getSignedFrom()`) :
		// c'est une date qu'elle engage, passée ensuite, qui compte comme livrée.
		$this->assertEquals(
			0,
			SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscriptionSigned, SubscriptionDistributionLib::getBySubscription($eSubscriptionSigned))['delivered'],
			'la date passée avant la signature compte comme livrée'
		);

		$this->backdate($eDistribution, 1);

		$this->assertEquals(
			1,
			SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscriptionSigned, SubscriptionDistributionLib::getBySubscription($eSubscriptionSigned))['delivered'],
			'la date passée ne compte pas comme livrée une fois la souscription signée'
		);

	}

	/** Un brouillon supprimé emporte ses dates, que `doDelete` laisserait sinon derrière lui. */
	public function testDeletingADraftTakesItsDatesWithIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Gautier'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(
			$cDistribution->count(),
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(),
			'le décor ne prouve rien : le brouillon n\'a aucune ligne à emporter'
		);

		SubscriptionLib::delete($eSubscription);

		$this->assertEquals(
			0,
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(),
			'les dates du brouillon supprimé restent en base, rattachées à une souscription qui n\'existe plus'
		);

	}

	/** L'état de chaque date d'une souscription, par identifiant de distribution. */
	private function statuses(Subscription $eSubscription): array {

		$statuses = [];

		foreach(SubscriptionDistributionLib::getBySubscription($eSubscription) as $eSubscriptionDistribution) {
			$statuses[$eSubscriptionDistribution['distribution']['id']] = $eSubscriptionDistribution['status'];
		}

		ksort($statuses);

		return $statuses;

	}

	/** Si cette souscription figure parmi celles que la lecture « par date » ramène. */
	private function subscribes(Distribution $eDistribution, Subscription $eSubscription): bool {

		foreach(SubscriptionDistributionLib::getByDistribution($eDistribution) as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['subscription']->is($eSubscription)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public function testTheLastPlaceGoesToWhoeverSignsFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['places' => 1]);

		$dates = $cDistribution->getIds();

		$eSubscriptionFirst = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $dates));
		$eSubscriptionSecond = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Dominique'), $eProduct, $ePoint, $dates));

		$this->assertEquals(1, SubscriptionLib::getPlacesLeft($eContract), 'un brouillon prend une place, alors qu\'il n\'engage personne (CL-37) : les deux adhérents n\'auraient pas pu remplir le formulaire');

		SubscriptionLib::sign($eSubscriptionFirst, $this->consent());

		$this->assertEquals(0, SubscriptionLib::getPlacesLeft($eContract), 'la signature ne prend pas la dernière place');

		// ⚠️ `sign()` conclut son `FailWatch` par `$fw->validate()`, qui **lève** une `FailAction` :
		// c'est la chaîne d'erreur du produit, et un test qui ne l'attrape pas se compte comme une
		// exception nue.
		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			SubscriptionLib::sign($eSubscriptionSecond, $this->consent());
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le second brouillon signe sur un contrat que la première signature a rempli');
		$this->assertTrue($fw->has('Subscription::contract.signFull'), 'le refus ne porte pas le nom que `ui/Alert.u.php` traduit : il remonterait un message vide et la page ne dirait rien');

		$this->assertEquals(
			Subscription::DRAFT,
			Subscription::model()->select('status')->whereId($eSubscriptionSecond['id'])->get()['status'],
			'le brouillon refusé ne reste pas brouillon : son adhérent ne pourrait ni le signer le jour où une place se libère, ni comprendre ce qu\'il est devenu'
		);

		// Les dates ne sont plus l'enjeu du refus : elles sont écrites depuis la création, et c'est
		// justement ce qui fait du brouillon un brouillon complet. Ce que le refus doit laisser
		// intact, c'est leur nombre, qu'une signature ne touche pas et ne redouble pas.
		$this->assertEquals(
			$cDistribution->count(),
			SubscriptionDistribution::model()->whereSubscription($eSubscriptionSecond)->count(),
			'la signature refusée a touché les dates du brouillon, que seule la création écrit'
		);

		// La limite levée, le même brouillon signe. C'est la preuve que le refus lit bien le contrat en
		// base et non un compte figé, et que `NULL` reste l'absence de la règle et non zéro place.
		$this->tune($eContract, ['places' => NULL]);

		SubscriptionLib::sign($eSubscriptionSecond, $this->consent());

		$this->assertEquals(
			Subscription::SIGNED,
			Subscription::model()->select('status')->whereId($eSubscriptionSecond['id'])->get()['status'],
			'un contrat qui ne limite pas ses places refuse quand même de signer'
		);

	}

	public function testCancelKeepsWhatWasDeliveredAndDropsTheRest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($cDistribution->count() < 5) {
			$this->assertFail('la saison n\'a pas assez de distributions pour couper une résiliation en son milieu');
			return;
		}

		$eCustomer = $this->customer($eStructureAmap, 'Dominique');

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertEquals(1, SubscriptionLib::countPlacesTaken($eContract), 'une souscription signée ne prend pas de place');

		$lastKept = $this->getDeliveryDate($this->nth($cDistribution, 2));

		// La résiliation part d'une souscription relue, comme la page la lit : l'étape `endAt.within`
		// pèse la date contre la période du contrat, que seule la sélection fait descendre.
		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, ['endAt' => $lastKept, 'canceledReason' => 'zzTest déménagement']);

		$eSubscriptionRead = Subscription::model()
			->select(['status', 'endAt', 'canceledAt', 'canceledReason'])
			->whereId($eSubscription['id'])
			->get();

		$this->assertEquals(Subscription::CANCELED, $eSubscriptionRead['status'], 'la souscription résiliée ne l\'est pas en base');
		$this->assertEquals($lastKept, $eSubscriptionRead['endAt'], 'la période n\'est pas raccourcie à la dernière distribution prise');
		$this->assertEquals('zzTest déménagement', $eSubscriptionRead['canceledReason'], 'le motif n\'est pas écrit');

		$this->assertEquals(
			3,
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(),
			'R-22 : la résiliation n\'a pas laissé les distributions jusqu\'à la dernière prise, ou n\'a pas sorti les suivantes'
		);

		$this->assertEquals(0, SubscriptionLib::countPlacesTaken($eContract), 'une souscription résiliée retient encore sa place');
		$this->assertEquals(1, SubscriptionLib::countEngagedByContract($eContract), 'le compte des engagements écarte les souscriptions résiliées, qui restent des engagements passés');
		$this->assertEquals(1, SubscriptionLib::countByContract($eContract), 'le compteur de l\'onglet a perdu la souscription résiliée, que la liste rend pourtant');

		// Le second geste d'une double résiliation : il n'écrit plus rien, et il ne doit pas non plus
		// retirer les dates postérieures à sa propre borne, qui est plus courte que celle retenue.
		$eSubscriptionAgain = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$eSubscriptionAgain['status'] = Subscription::SIGNED;

		SubscriptionLib::cancel($eSubscriptionAgain, [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
			'canceledReason' => 'zzTest second envoi'
		]);

		$eSubscriptionRead = Subscription::model()
			->select(['endAt', 'canceledReason'])
			->whereId($eSubscription['id'])
			->get();

		$this->assertEquals($lastKept, $eSubscriptionRead['endAt'], 'une seconde résiliation a raccourci une période déjà arrêtée');
		$this->assertEquals('zzTest déménagement', $eSubscriptionRead['canceledReason'], 'une seconde résiliation a réécrit le motif');

		$this->assertEquals(
			3,
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->count(),
			'une seconde résiliation a retiré des dates que la première avait gardées'
		);

	}

	public function testSubscriberEngagesHimselfAndTheProducerEngagesAnyone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerMine = $this->customer($eStructureAmap, 'Salarié', $this->getUser($this->userEmployee));
		$eCustomerNeighbour = $this->customer($eStructureAmap, 'Voisine');

		$this->connect($this->userEmployee);

		$eSubscription = SubscriptionLib::getNew($eContract);
		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		$this->assertEquals(
			[$eCustomerMine['id']],
			$eSubscription['cCustomerSubscriber']->getIds(),
			'un adhérent voit d\'autres fiches que la sienne dans la liste que `build()` accepte'
		);

		$fw = new \FailWatch();
		$eSubscription->build(SubscriptionLib::getPropertiesCreate(), $this->post($eContract, $eCustomerNeighbour, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertTrue($fw->has('Subscription::customer.owned'), 'un adhérent engage son voisin : le droit pèse l\'acteur, il ne peut pas voir ce que le POST apporte');

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le refus a pourtant écrit');

		// Le producteur, lui, engage n'importe quel adhérent du collectif : c'est l'écran « Inscrire ».
		$this->connect($this->userProducer);

		$eSubscriptionProducer = SubscriptionLib::getNew($eContract);
		SubscriptionLib::prepareCreate($eSubscriptionProducer, $eStructureAmap);

		$this->assertTrue(
			$eSubscriptionProducer['cCustomerSubscriber']->offsetExists($eCustomerNeighbour['id']),
			'le producteur ne peut pas engager un adhérent du collectif'
		);

	}

	/**
	 * Les six refus de la création que rien n'assertait, et leur contrôle.
	 *
	 * Chacun se joue en remplaçant, sur l'élément que `prepareCreate()` a rempli, la seule valeur que
	 * le décor ne sait pas produire, puis en construisant. C'est l'étape qui est éprouvée, pas le
	 * compteur qui l'alimente : ces collections sont posées ailleurs et couvertes ailleurs, et les
	 * fabriquer pour de vrai demanderait un contrat plein, une adhésion expirée et un second
	 * collectif, c'est-à-dire un décor par refus.
	 *
	 * Les deux sens sont joués à chaque fois, parce qu'une étape qui refuse tout refuse aussi le
	 * geste légitime, et un test qui ne regarde qu'un sens ne le verrait pas.
	 */
	public function testEachRefusalOfTheCreationStillRefuses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Irina');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Jonas');

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$refuse = function(array $input, ?\Closure $alter = NULL) use ($eStructureAmap, $eContract): \FailWatch {

			$eSubscription = SubscriptionLib::getNew($eContract);
			SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
			SubscriptionLib::prepareKept($eSubscription, $input);

			if($alter !== NULL) {
				$alter($eSubscription);
			}

			$fw = new \FailWatch();
			$eSubscription->build(SubscriptionLib::getPropertiesCreate(), $input);

			return $fw;

		};

		$fw = $refuse($input);
		$this->assertTrue($fw->ok(), 'le POST légitime du décor est refusé : les cas ci-dessous ne prouveraient rien');

		$fw = $refuse($input, fn(Subscription $e) => $e['cContractSubscribable'] = new \Collection());
		$this->assertTrue($fw->has('Subscription::contract.subscribable'), 'un contrat hors de la liste souscriptible est accepté');

		$fw = $refuse($input, function(Subscription $e) {
			$e['placesLeft'] = 0;
			$e['placesLeftOther'] = 0;
		});
		$this->assertTrue($fw->has('Subscription::contract.full'), 'un contrat sans place restante est accepté');

		$fw = $refuse($input, function(Subscription $e) {
			$e['placesLeft'] = 1;
			$e['placesLeftOther'] = 1;
		});
		$this->assertFalse($fw->has('Subscription::contract.full'), 'la dernière place est refusée');

		$fw = $refuse($input, function(Subscription $e) {
			$e['membershipRequired'] = TRUE;
			$e['cCustomerMembershipValid'] = new \Collection();
		});
		$this->assertTrue($fw->has('Subscription::customer.membership'), 'un adhérent sans adhésion à jour souscrit à un contrat qui l\'exige');

		$fw = $refuse($input, fn(Subscription $e) => $e['membershipRequired'] = FALSE);
		$this->assertFalse($fw->has('Subscription::customer.membership'), 'l\'adhésion est exigée par un contrat qui ne la demande pas');

		$fw = $refuse($input, fn(Subscription $e) => $e['cShopPointServed'] = new \Collection());
		$this->assertTrue($fw->has('Subscription::shopPoint.served'), 'un point de retrait que le contrat ne dessert pas est accepté');

		$inputSecond = $input;
		$inputSecond['customerSecond'] = $eCustomerSecond['id'];

		$fw = $refuse($inputSecond);
		$this->assertTrue($fw->ok(), 'un second adhérent du collectif est refusé');

		$fw = $refuse($inputSecond, fn(Subscription $e) => $e['cCustomerAmap'] = new \Collection());
		$this->assertTrue($fw->has('Subscription::customerSecond.owned'), 'un second adhérent étranger au collectif est accepté');

		$inputDuplicate = $input;
		$inputDuplicate['customerSecond'] = $eCustomer['id'];

		$fw = $refuse($inputDuplicate);
		$this->assertTrue($fw->has('Subscription::customerSecond.duplicate'), 'la même personne est acceptée deux fois sur la même souscription');

	}

	/**
	 * Un foyer accepté par le formulaire souscrit à un contrat de collectif qui exige l'adhésion :
	 * l'acceptation lui donne une adhésion valide, la seule que la signature admet. Le décor n'a pas
	 * de cotisation, donc aucune vente : c'est l'état de l'adhésion seul qui est éprouvé.
	 */
	public function testAHouseholdAcceptedFromTheFormSubscribes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['form', 'membership'];
		$eConfiguration['formFields'] = [];
		$eConfiguration['formCapacity'] = NULL;

		ConfigurationLib::update($eConfiguration, ['features', 'formFields', 'formCapacity']);

		$this->setMembershipPrice($eStructureAmap, NULL);

		$this->forgetSeed();

		$this->executePage('amap/'.$this->amap.'/adherer/:doCreate', [
			'firstName' => 'Kenza',
			'lastName' => 'zzTest WAITING',
			'email' => 'zztest.kenza@example.org',
			'phone' => '0639980000'
		]);

		$eMembershipRequest = MembershipRequest::model()
			->select(['id', 'token'])
			->whereAmap($eStructureAmap)
			->whereEmail('zztest.kenza@example.org')
			->get();

		$this->assertTrue($eMembershipRequest->notEmpty(), 'témoin : la demande est reçue');
		$this->assertEquals([\AmapBaseAction::class, NULL], $this->executePage('amap/'.$this->amap.'/adherer/confirmer', ['token' => $eMembershipRequest['token']], 'GET'), 'le lien de l\'e-mail se suit');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau l\'accepte');

		$eMembershipRequest = MembershipRequestLib::getById($eMembershipRequest['id']);

		$this->assertEquals(Membership::VALID, MembershipLib::getById($eMembershipRequest['membership']['id'])['status'], 'son adhésion est valide');

		$this->connect($this->userProducer);

		$eStructureAmap = $this->getStructure($this->amap);

		$eSubscription = SubscriptionLib::getNew($eContract);
		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		$this->assertTrue($eSubscription['membershipRequired'], 'témoin : le collectif exige l\'adhésion');

		$input = $this->post($eContract, $eMembershipRequest['customer'], $eProduct, $ePoint, $cDistribution->getIds());

		SubscriptionLib::prepareKept($eSubscription, $input);

		$fw = new \FailWatch();
		$eSubscription->build(SubscriptionLib::getPropertiesCreate(), $input);

		$this->assertFalse($fw->has('Subscription::customer.membership'), 'le foyer accepté souscrit');
		$this->assertTrue($fw->ok(), 'sans aucun autre refus');

	}

	/**
	 * Les deux refus de la résiliation que rien n'assertait, et leur contrôle. La souscription est
	 * relue avant, comme la page la lit : `endAt.within` pèse la date contre la période du contrat,
	 * que seule la sélection fait descendre.
	 */
	public function testEachRefusalOfTheCancellationStillRefuses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($cDistribution->count() < 3) {
			$this->assertFail('la saison n\'a pas assez de distributions pour éprouver les bornes d\'une résiliation');
			return;
		}

		$eCustomer = $this->customer($eStructureAmap, 'Kenza');

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));
		SubscriptionLib::sign($eSubscription, $this->consent());

		$refuse = function(string $endAt) use ($eSubscription): \FailWatch {

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

			$fw = new \FailWatch();
			$eSubscriptionRead->build(['endAt', 'canceledReason'], ['endAt' => $endAt, 'canceledReason' => 'zzTest borne']);

			return $fw;

		};

		$fw = $refuse($this->getDeliveryDate($this->nth($cDistribution, 1)));
		$this->assertTrue($fw->ok(), 'une résiliation en milieu de saison est refusée : les deux cas ci-dessous ne prouveraient rien');

		$fw = $refuse($this->day(-40));
		$this->assertTrue($fw->has('Subscription::endAt.consistency'), 'une fin posée avant le début de la souscription est acceptée');

		$fw = $refuse($this->day(400));
		$this->assertTrue($fw->has('Subscription::endAt.within'), 'une fin posée après la fin du contrat est acceptée');

		$fw = $refuse('pas une date');
		$this->assertTrue($fw->has('Subscription::endAt.check'), 'une date illisible est acceptée');

	}

	/**
	 * Le refus d'un tableau par le cast du cadriciel, sur les deux modules et dans les deux sens. Un
	 * POST ne porte que des chaînes et des tableaux, et sans ce refus le cast écrirait `1.0` pour une
	 * quantité et la chaîne littérale « Array » pour un motif.
	 */
	public function testAValuePostedAsAnArrayIsRefused(): void {

		$cas = [
			['\amap\Subscription', 'number', 'Subscription::number.check', ['2'], '2'],
			['\amap\Subscription', 'canceledReason', 'Subscription::canceledReason.check', ['zzTest motif'], 'zzTest motif'],
			['\amap\SubscriptionDistribution', 'status', 'SubscriptionDistribution::status.check', [SubscriptionDistribution::KEPT], SubscriptionDistribution::KEPT]
		];

		// Le nom de l'élément ne peut pas porter son module, la boucle en traversant deux : il reste
		// donc dans la closure, qui ne rend que ce que les assertions lisent.
		$build = function(string $class, string $property, mixed $value): array {

			$e = new $class();

			$fw = new \FailWatch();
			$e->build([$property], [$property => $value]);

			return [$fw, $e->offsetExists($property)];

		};

		foreach($cas as [$class, $property, $failName, $array, $scalar]) {

			[$fw, $posee] = $build($class, $property, $array);

			$this->assertTrue($fw->has($failName), $property.' posté en tableau est accepté');
			$this->assertFalse($posee, $property.' posté en tableau arrive quand même sur l\'élément');

			[$fw, $posee] = $build($class, $property, $scalar);

			$this->assertFalse($fw->has($failName), $property.' posté normalement est pris pour un tableau');
			$this->assertTrue($posee, $property.' posté normalement n\'arrive pas sur l\'élément');

		}

	}

	/**
	 * Le consentement est exigé **à la signature** et nulle part ailleurs. Il a quitté
	 * `getPropertiesCreate()` le 25/09 : il y rendait les deux cases obligatoires.
	 */
	public function testEngagementIsRequired(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Gabriel');

		// Les conditions particulières ne se demandent que sur un contrat qui en porte.
		$this->tune($eContract, ['conditions' => '<main><p>Paniers retirés avant 19h30</p></main>']);

		// Le brouillon se crée sans que rien ne demande l'engagement : le formulaire ne porte plus les
		// cases, et `post()` est exactement ce qu'il poste.
		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertFalse((bool)$eSubscription['acceptConditions'], 'une souscription créée sans les cases les porte quand même');

		$this->assertEquals(
			[\FailAction::class, 'Subscription::acceptConditions.check, Subscription::acceptCharter.check'],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']]),
			'signer sans les deux cases est accepté : le schéma d\'un `bool` accueille ses deux valeurs, et rien ne distingue une case cochée d\'une case laissée vide'
		);

		$this->assertEquals(
			Subscription::DRAFT,
			Subscription::model()->select('status')->whereId($eSubscription['id'])->get()['status'],
			'le refus du consentement laisse quand même la souscription signée : l\'état et les cases partent dans la même écriture'
		);

	}

	/**
	 * Un brouillon qui ne retient plus rien ne se signe pas.
	 *
	 * Le cas se rencontre sur un brouillon laissé de côté, dont le calendrier du contrat a défilé, et
	 * sur un contrat dont le producteur a retiré les distributions que le brouillon gardait. Signer
	 * n'engagerait alors aucune date pour 0,00 €, et le panneau n'aurait que des zéros à peser.
	 */
	public function testSigningNeedsSomethingToEngage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Gontran');

		// Relue : `acceptSign()` pèse le collectif du contrat, et l'élément que `build()` a rempli ne
		// porte de son contrat que l'id posté.
		$eSubscription = SubscriptionLib::getById($this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()))['id'], Subscription::getSelection());

		$this->assertTrue($eSubscription->acceptSign(), 'un brouillon qui retient ses dates ne se signe pas');

		SubscriptionDistribution::model()->whereSubscription($eSubscription)->delete();

		$this->assertFalse($eSubscription->acceptSign(), 'un brouillon qui ne retient plus aucune distribution se signe quand même, pour un montant nul');

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptSign'],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']] + $this->consent()),
			'la route accepte de signer un brouillon vidé de ses dates'
		);

		$this->assertEquals(
			Subscription::DRAFT,
			Subscription::model()->select('status')->whereId($eSubscription['id'])->get()['status'],
			'le brouillon vidé de ses dates est passé signé'
		);

	}

	/**
	 * Un brouillon d'avant le 25/09 porte les deux cases à `TRUE` : il les a reçues de sa création,
	 * où l'engagement se demandait encore. Signer sans les cocher devant le panneau doit quand même
	 * être refusé, ce qui suppose que `build()` écrase la valeur portée par la ligne au lieu de la
	 * laisser en place quand le navigateur ne poste rien.
	 */
	public function testEngagementInheritedFromBaseDoesNotSign(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Gaspard');

		// Les conditions particulières ne se demandent que sur un contrat qui en porte.
		$this->tune($eContract, ['conditions' => '<main><p>Paniers retirés avant 19h30</p></main>']);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$eSubscription['acceptConditions'] = TRUE;
		$eSubscription['acceptCharter'] = TRUE;

		Subscription::model()->select(['acceptConditions', 'acceptCharter'])->update($eSubscription);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::acceptConditions.check, Subscription::acceptCharter.check'],
			$this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id']]),
			'une case que le navigateur ne poste pas laisse passer celle que la ligne portait déjà : le consentement se donne devant le panneau, pas à la création'
		);

		$this->assertEquals(
			Subscription::DRAFT,
			Subscription::model()->select('status')->whereId($eSubscription['id'])->get()['status'],
			'le refus laisse quand même la souscription signée'
		);

	}

	public function testEngagementCheckedIsAccepted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Hanna');

		// Les conditions particulières ne se demandent que sur un contrat qui en porte.
		$this->tune($eContract, ['conditions' => '<main><p>Paniers retirés avant 19h30</p></main>']);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionLib::sign($eSubscription, $this->consent());

		// Relu en base et non sur l'élément : les deux cases sont construites hors des listes du Lib,
		// donc rien ne les emmène dans l'écriture si `sign()` ne les nomme pas dans sa sélection.
		$eSubscriptionSigned = Subscription::model()
			->select(['status', 'acceptConditions', 'acceptCharter'])
			->whereId($eSubscription['id'])
			->get();

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionSigned['status'], 'les deux cases cochées sont refusées');
		$this->assertTrue((bool)$eSubscriptionSigned['acceptConditions'], 'les conditions acceptées ne sont pas écrites en base');
		$this->assertTrue((bool)$eSubscriptionSigned['acceptCharter'], 'la charte lue n\'est pas écrite en base');

	}

	public function testMergeCarriesTheThreeColumnsAndEmptiesTheSecond(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerKept = $this->customer($eStructureAmap, 'Inès');
		$eCustomerMerged = $this->customer($eStructureAmap, 'Inès bis');

		$input = $this->post($eContract, $eCustomerKept, $eProduct, $ePoint, $cDistribution->getIds());
		$input['customerSecond'] = $eCustomerMerged['id'];

		$eSubscriptionShared = $this->subscribe($eStructureAmap, $eContract, $input);

		$eSubscriptionOther = $this->subscribe(
			$eStructureAmap,
			$eContract,
			$this->post($eContract, $eCustomerMerged, $eProduct, $ePoint, $cDistribution->getIds())
		);

		$eCustomerProducer = $eSubscriptionOther['customerProducer'];

		SubscriptionLib::updateCustomer($eCustomerMerged, $eCustomerKept);

		$eSubscriptionOtherRead = Subscription::model()->select(['customer', 'customerSecond'])->whereId($eSubscriptionOther['id'])->get();
		$eSubscriptionSharedRead = Subscription::model()->select(['customer', 'customerSecond'])->whereId($eSubscriptionShared['id'])->get();

		$this->assertEquals($eCustomerKept['id'], $eSubscriptionOtherRead['customer']['id'], 'la fiche absorbée reste le premier adhérent de sa souscription');
		$this->assertEquals($eCustomerKept['id'], $eSubscriptionSharedRead['customer']['id'], 'le premier adhérent a changé alors qu\'il n\'était pas absorbé');

		$this->assertTrue(
			$eSubscriptionSharedRead['customerSecond']->empty(),
			'les deux fiches fusionnées se rejoignent sur la même souscription et la personne y reste engagée deux fois'
		);

		// La troisième colonne désigne une fiche du producteur et non du collectif : elle suit par le
		// même appel, la fusion pouvant venir de l'un ou l'autre côté.
		$eCustomerProducerKept = $this->customer($this->getStructure($this->structureFirst), 'Inès chez le producteur');

		SubscriptionLib::updateCustomer($eCustomerProducer, $eCustomerProducerKept);

		$this->assertEquals(
			$eCustomerProducerKept['id'],
			Subscription::model()->select('customerProducer')->whereId($eSubscriptionOther['id'])->get()['customerProducer']['id'],
			'la fiche du producteur ne suit pas la fusion'
		);

	}

	public function testALostDistributionUntiesWhatWasPostponedToIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($cDistribution->count() < 3) {
			$this->assertFail('la saison n\'a pas assez de distributions pour éprouver un report');
			return;
		}

		$eCustomer = $this->customer($eStructureAmap, 'Noé');

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionLib::sign($eSubscription, $this->consent());

		$eDistributionLost = $this->nth($cDistribution, 0);
		$eDistributionPostponed = $this->nth($cDistribution, 1);

		$eSubscriptionDistributionPostponed = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionPostponed)
			->get();

		$eSubscriptionDistributionPostponed['postponedTo'] = $eDistributionLost;

		SubscriptionDistributionLib::update($eSubscriptionDistributionPostponed, ['postponedTo']);

		SubscriptionDistributionLib::deleteByDistribution($eDistributionLost);

		$this->assertEquals(
			0,
			SubscriptionDistribution::model()->whereSubscription($eSubscription)->whereDistribution($eDistributionLost)->count(),
			'R-30 : la date annulée laisse ses engagements derrière elle'
		);

		$eSubscriptionDistributionRead = SubscriptionDistribution::model()
			->select(['id', 'postponedTo'])
			->whereId($eSubscriptionDistributionPostponed['id'])
			->get();

		$this->assertTrue($eSubscriptionDistributionRead->exists(), 'la ligne qui avait reporté sa quantité a disparu avec la date de destination');
		$this->assertTrue($eSubscriptionDistributionRead['postponedTo']->empty(), 'le report pointe encore une date qui n\'existe plus');

	}


	/**
	 * Le second dénominateur des cartes et de la fiche, qui ne coûte aucune requête et ne peut pas
	 * passer sous zéro. Sur une saison, c'est le maximum du contrat moins les dates que la souscription
	 * a laissées en signant ; une commande par date garde son minimum de distributions, pesé sur ses
	 * dates signées.
	 */
	public function testAbsencesAllowedFollowTheSubscriptionAndNeverGoBelowZero(): void {

		$eContract = new Contract(['profile' => Contract::SEASON_BASKET, 'distributionsMin' => NULL, 'absencesMax' => 3]);

		$this->assertEquals(3, SubscriptionLib::getAbsencesAllowed($eContract, 0, 8), 'une souscription qui a tout retenu n\'a pas le maximum d\'absences du contrat');
		$this->assertEquals(1, SubscriptionLib::getAbsencesAllowed($eContract, 2, 8), 'les dates laissées à la signature ne comptent pas parmi les absences');

		$this->assertEquals(
			0,
			SubscriptionLib::getAbsencesAllowed($eContract, 4, 8),
			'une souscription qui a laissé plus de dates que le maximum ouvre des absences'
		);

		$this->assertEquals(
			2,
			SubscriptionLib::getAbsencesAllowed(new Contract(['profile' => Contract::SEASON_BASKET, 'distributionsMin' => NULL, 'absencesMax' => 6]), 0, 2),
			'un maximum plus grand que les dates de la souscription ouvre plus d\'absences qu\'elle n\'a de distributions'
		);

		$this->assertEquals(
			0,
			SubscriptionLib::getAbsencesAllowed($eContract, NULL, 8),
			'une souscription sans le compte de ses dates laissées ouvre des absences sur un contrat qui les limite'
		);

		$this->assertEquals(
			NULL,
			SubscriptionLib::getAbsencesAllowed(new Contract(['profile' => Contract::SEASON_BASKET, 'distributionsMin' => NULL, 'absencesMax' => NULL]), 0, 8),
			'un contrat sans maximum borne pourtant les absences, et la carte afficherait une fraction'
		);

		$eContractByDate = new Contract(['profile' => Contract::ORDER_BY_DATE, 'distributionsMin' => 5, 'absencesMax' => NULL]);

		$this->assertEquals(3, SubscriptionLib::getAbsencesAllowed($eContractByDate, NULL, 8), 'les absences d\'une commande par date ne sont pas le jeu de la souscription moins le minimum');

		$this->assertEquals(
			0,
			SubscriptionLib::getAbsencesAllowed($eContractByDate, NULL, 3),
			'un jeu plus court que le minimum ouvre des absences, alors qu\'un contrat ne peut pas demander plus de dates qu\'une souscription n\'en tient'
		);

	}

	/**
	 * Ce que la fiche appelle « livrées » et « à venir », et la prochaine date que porte chaque carte.
	 *
	 * Les deux se lisent sur la même collection, celle que l'écran charge déjà, et la coupure est
	 * `\Clock::date()` : les dates reculent après la signature, jamais les lignes.
	 */
	public function testTheFiguresSplitWhatIsDeliveredFromWhatIsUpcoming(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($cDistribution->count() < 5) {
			$this->assertFail('la saison n\'a pas assez de distributions pour poser deux livrées, une absence et un reste');
			return;
		}

		$eCustomer = $this->customer($eStructureAmap, 'Fanny');

		$dates = $cDistribution->getIds();
		array_pop($dates);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $dates));

		SubscriptionLib::sign($eSubscription, $this->consent());

		// Les deux premières dates passent derrière nous **après** la signature : reculées avant, elles
		// seraient tombées hors de la période et la souscription ne les aurait jamais semées.
		$this->backdate($this->nth($cDistribution, 0), 10);
		$this->backdate($this->nth($cDistribution, 1), 3);

		$counts = SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscription, SubscriptionDistributionLib::getBySubscription($eSubscription));

		$this->assertEquals(2, $counts['delivered'], 'les dates passées ne sont pas comptées comme livrées');
		$this->assertEquals(count($dates) - 2, $counts['upcoming'], 'les dates restantes ne sont pas comptées comme à venir');

		$this->assertEquals(
			count($dates),
			$counts['delivered'] + $counts['upcoming'],
			'l\'absence posée entre dans les deux comptes, qui ne portent que les dates retenues'
		);

		// ⚠️ Le contrat est reposé plein : `build()` a remplacé le délégué par l'élément nu que le POST
		// portait, et l'écran, lui, lit une souscription chargée par sa sélection.
		$eSubscription['contract'] = $eContract;

		// L'en-tête décide « Changer de formule » sur ce compte, que la fiche a déjà payé, et l'action le
		// relit : c'est la même méthode dans les deux cas, et ce test éprouve ses deux chemins l'un
		// contre l'autre. Le jour où le compte passé en argument cesserait de dire ce que la relecture
		// dit, l'écran proposerait un geste que la route refuse.
		$this->assertEquals(
			$eSubscription->assertUpdateProduct(),
			$eSubscription->assertUpdateProduct($counts['delivered']),
			'l\'en-tête et l\'action ne jugent plus « Changer de formule » pareil, une fois des distributions livrées'
		);

		$this->assertEquals(
			FALSE,
			$eSubscription->assertUpdateProduct($counts['delivered']),
			'« Changer de formule » s\'offre encore alors que deux distributions sont livrées'
		);

		$cSubscription = new \Collection([$eSubscription['id'] => $eSubscription]);

		SubscriptionDistributionLib::fillSubscriptionsNextDistribution($cSubscription);

		$this->assertEquals(
			$this->nth($cDistribution, 2)['id'],
			$eSubscription['eDistributionNext']['id'],
			'la prochaine date retenue n\'est pas la première qui reste devant'
		);

		// Un brouillon n'a aucune ligne : sa carte n'a pas de prochaine date, et l'élément vide est ce
		// qui le dit sans faire lever la lecture.
		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Gaspard'), $eProduct, $ePoint, $dates));

		$cSubscriptionDraft = new \Collection([$eSubscriptionDraft['id'] => $eSubscriptionDraft]);

		SubscriptionDistributionLib::fillSubscriptionsNextDistribution($cSubscriptionDraft);

		$this->assertTrue($eSubscriptionDraft['eDistributionNext']->empty(), 'une souscription sans ligne engagée porte pourtant une prochaine date');

	}

	/**
	 * La tuile du montant engagé somme ce que la fiche a déjà payé, et le brouillon n'y entre pas.
	 *
	 * Le témoin est dans le test : le brouillon porte lui aussi un montant, non nul, posé par le même
	 * remplissage. Sans lui, un total juste ne prouverait rien, il le serait tout autant si le
	 * brouillon valait zéro, et la règle qui l'écarte pourrait disparaître sans que rien ne tombe.
	 */
	public function testTheEngagedAmountSumsWhatIsSignedAndLeavesTheDraftOut(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$dates = $cDistribution->getIds();

		$eSubscriptionSigned = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Hortense'), $eProduct, $ePoint, $dates));

		SubscriptionLib::sign($eSubscriptionSigned, $this->consent());

		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Isidore'), $eProduct, $ePoint, $dates));

		$eSubscriptionSigned['contract'] = $eContract;
		$eSubscriptionDraft['contract'] = $eContract;

		$cSubscription = new \Collection([
			$eSubscriptionSigned['id'] => $eSubscriptionSigned,
			$eSubscriptionDraft['id'] => $eSubscriptionDraft
		]);

		SubscriptionDistributionLib::fillSubscriptions($cSubscription);

		$eContract['cSubscription'] = $cSubscription;

		$this->assertTrue($eSubscriptionSigned['amount'] > 0, 'la souscription signée ne porte aucun montant, le remplissage n\'a pas tourné');
		$this->assertTrue($eSubscriptionDraft['amount'] > 0, 'le brouillon ne porte aucun montant, son exclusion du total ne prouverait rien');

		$this->assertEquals(
			$eSubscriptionSigned['amount'],
			SubscriptionLib::getSignedAmountByContract($eContract),
			'le montant engagé du contrat n\'est pas celui de sa seule souscription signée'
		);

	}

	/**
	 * Les trois raisons qui remplacent le formulaire par une phrase, et les deux contrats qui gardent
	 * leur 404.
	 */
	public function testTheContractThatIsNoLongerSubscribableSaysWhy(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducer = $this->link($this->structureFirst);

		$eContractOver = $this->contract($eProducer, $this->day(30), $this->day(120));
		$eContractClosed = $this->contract($eProducer, $this->day(30), $this->day(120));
		$eContractDenied = $this->contract($eProducer, $this->day(30), $this->day(120));
		$eContractOpen = $this->contract($eProducer, $this->day(30), $this->day(120));
		$eContractDraft = $this->contract($eProducer, $this->day(30), $this->day(120));

		// La période passée s'écrit et ne se poste pas : `build()` refuse une saison derrière nous, et
		// c'est bien un contrat d'hier qu'on veut ici.
		$this->movePeriod($eContractOver, $this->day(-120), $this->day(-30));
		$this->movePeriod($eContractDenied, $this->day(-10), $this->day(120));

		$this->tune($eContractClosed, ['subscriptionEndAt' => $this->day(-1)]);
		$this->tune($eContractDenied, ['subscriptionLate' => Contract::DENIED]);

		$this->open($eContractOver);
		$this->open($eContractClosed);
		$this->open($eContractDenied);
		$this->open($eContractOpen);

		$this->assertEquals(SubscriptionLib::REFUSED_OVER, SubscriptionLib::getRefusal($eContractOver), 'une saison terminée ne dit pas qu\'elle l\'est');
		$this->assertEquals(SubscriptionLib::REFUSED_SUBSCRIPTION_CLOSED, SubscriptionLib::getRefusal($eContractClosed), 'une clôture dépassée ne dit pas qu\'elle l\'est');
		$this->assertEquals(SubscriptionLib::REFUSED_LATE_DENIED, SubscriptionLib::getRefusal($eContractDenied), 'B-7 : un contrat commencé qui refuse l\'entrée tardive ne dit pas pourquoi');
		$this->assertEquals(NULL, SubscriptionLib::getRefusal($eContractOpen), 'un contrat souscriptible porte un refus');

		$this->assertEquals(
			$eContractOver['id'],
			ContractLib::getPublicByAmapAndId($eStructureAmap, $eContractOver['id'])['id'],
			'un contrat publié du collectif n\'est plus lisible une fois sa saison finie, et son porteur de lien obtient une page d\'erreur'
		);

		$this->assertTrue(
			ContractLib::getPublicByAmapAndId($eStructureAmap, $eContractDraft['id'])->empty(),
			'un brouillon se lit par son identifiant, alors qu\'il n\'a jamais été publié'
		);

	}

	/**
	 * Inscrire un adhérent appartient au producteur qui gère, au bureau du collectif et au référent
	 * que le producteur a désigné (R-62), et à personne d'autre.
	 *
	 * Le droit est posé une fois sur le contrat, parce que trois endroits doivent répondre pareil : la
	 * porte de l'onglet Souscriptions, la route d'inscription, et le délai de gestion que
	 * `canSubscribe()` accorde après la clôture. Le bureau et le référent héritent donc du délai, et
	 * l'emploient sur l'écran d'inscription du collectif (`SubscriptionEnroll.t.php`).
	 */
	public function testEnrollingBelongsToTheProducerTheOfficeAndTheReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , ] = $this->scene();

		// `scene()` laisse le producteur connecté.
		$this->assertTrue($eContract->canEnroll(), 'le producteur qui gère la structure n\'inscrit personne sur son propre contrat');

		$this->connect(self::USER);

		$this->assertTrue($eContract->canEnroll(), 'le bureau du collectif n\'inscrit personne sur le contrat d\'un producteur');

		$this->connect($this->userEmployee);

		$this->assertFalse($eContract->canEnroll(), 'un adhérent sans désignation inscrit quelqu\'un sur le contrat d\'un producteur');

		// Le délai de gestion suit le droit : clôture d'hier, deux jours de délai, et seul celui qui
		// inscrit souscrit encore.
		$this->tune($eContract, ['subscriptionEndAt' => $this->day(-1), 'subscriptionDelay' => 2]);

		$this->assertFalse(
			new Subscription(['contract' => $eContract])->canSubscribe(),
			'le délai de gestion est accordé à qui n\'inscrit pas, ce qui rouvrirait la souscription à tout le collectif'
		);

		$this->connect(self::USER);

		$this->assertTrue(
			new Subscription(['contract' => $eContract])->canSubscribe(),
			'le bureau perd le délai de gestion que le producteur garde, alors qu\'il inscrit comme lui'
		);

		ReferentLib::create(new Referent([
			'producer' => $eContract['producer'],
			'user' => $this->getUser($this->userEmployee)
		]));

		$this->connect($this->userEmployee);

		$this->assertTrue($eContract->canEnroll(), 'le référent désigné par ce producteur n\'inscrit personne sur ses contrats');

		$this->assertTrue(
			new Subscription(['contract' => $eContract])->canSubscribe(),
			'le référent perd le délai de gestion que le producteur garde, alors que R-62 lui donne la même inscription'
		);

	}

	/**
	 * Le bouton « Inscrire un adhérent » et la route `…/inscrire` répondent la même chose, sur les
	 * quatre refus de la route comme sur le droit.
	 *
	 * ⚠️ Aucun de ces refus ne change `status`, qui vaut `OPEN` dans les cinq cas ci-dessous : un
	 * onglet qui ne lirait que lui proposerait un bouton primaire dont la route rend un 403.
	 *
	 * `placesLeft` et `pointsServed` sont posés comme `page/contract.p.php` les pose, par les deux
	 * lectures que l'élément ne fait pas lui-même.
	 */
	public function testTheEnrollButtonAnswersLikeTheEnrollRoute(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , ] = $this->scene();

		$eContract['placesLeft'] = SubscriptionLib::getPlacesLeft($eContract);
		$eContract['pointsServed'] = ProducerLib::getPointsByAmap($eContract['producer']['amap'])->count();

		$this->assertTrue($eContract->assertEnroll(), 'le producteur n\'a pas son bouton sur un contrat ouvert qui accueille encore');

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(-1), 'subscriptionDelay' => NULL]);

		$this->assertEquals(Contract::OPEN, $eContract['status'], 'la clôture des souscriptions ferme aussi le contrat, ce qui rendrait ce test inutile');
		$this->assertFalse($eContract->assertEnroll(), 'le bouton reste offert une fois les souscriptions closes, et la route rend alors un 403');

		$this->tune($eContract, ['subscriptionEndAt' => NULL, 'subscriptionDelay' => NULL]);

		$this->assertTrue($eContract->assertEnroll(), 'une clôture retirée laisse le bouton refusé');

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->assertTrue($eContract->assertEnroll(), 'le producteur n\'a pas son bouton sur un contrat commandé par date');

		$this->tune($eContract, ['profile' => Contract::SEASON_BASKET]);

		$eContract['placesLeft'] = 0;

		$this->assertFalse($eContract->assertEnroll(), 'le bouton reste offert quand toutes les places sont prises');

		$eContract['placesLeft'] = NULL;

		$this->assertTrue($eContract->assertEnroll(), 'un contrat qui ne limite pas ses places prend ce `NULL` pour une place manquante');

		$eContract['pointsServed'] = 0;

		$this->assertFalse($eContract->assertEnroll(), 'le bouton reste offert sur un contrat que plus aucun point actif ne sert, et son formulaire n\'a pas d\'issue');

		$eContract['pointsServed'] = 1;

		// B-7 : commencé, un contrat qui refuse les souscriptions en cours de route n'en prend plus.
		$this->tune($eContract, ['startAt' => $this->day(0), 'subscriptionLate' => Contract::DENIED]);

		$this->assertFalse($eContract->assertEnroll(), 'le bouton reste offert sur un contrat commencé qui refuse les souscriptions en cours de route, et son dernier bouton refuse alors');

		$this->tune($eContract, ['subscriptionLate' => Contract::PRORATA]);

		$this->assertTrue($eContract->assertEnroll(), 'un contrat commencé qui prend les souscriptions au prorata perd son bouton');

		$this->connect($this->userEmployee);

		$this->assertFalse($eContract->assertEnroll(), 'un adhérent sans désignation obtient le bouton d\'inscription du producteur');

	}

	/**
	 * R-13 et B-10 : une formule qu'un engagement désigne ne se retire plus du contrat.
	 *
	 * ⚠️ Le brouillon ne retient rien, et c'est ce que la seconde moitié éprouve : sans cette borne,
	 * un brouillon jamais signé gèlerait la liste des produits d'un contrat pour toute la saison.
	 *
	 * `ContractProduct::acceptWrite()` ne refuse que le contrat archivé, et `Product.l.php` garde le
	 * produit vivant tant qu'une ligne le désigne : c'est bien `synchronize()` qui tenait le seul
	 * chemin par lequel `amapSubscription.product` pouvait désigner une formule absente du contrat.
	 */
	public function testAnEngagedProductNoLongerLeavesTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->subscribe(
			$eStructureAmap,
			$eContract,
			$this->post($eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution->getIds())
		);

		$eCatalog = \catalog\Catalog::model()
			->select('id')
			->whereStructure($this->structureFirst)
			->get();

		// Une seconde formule reste sur le contrat dans les deux moitiés : un contrat ouvert garde
		// toujours au moins un produit (R1), et la liste vide serait refusée pour cette raison-là.
		$eProductOther = $this->product();

		$this->offer($eCatalog, $eProductOther);
		$this->line($eContract, $eProductOther, $eCatalog);

		$postedOther = [
			'product' => [0 => $eProductOther['id']],
			'catalog' => [0 => $eCatalog['id']],
			'number' => [0 => '1']
		];

		// Le brouillon ne gèle rien : la liste sans la formule efface sa ligne, et le contrat la
		// retrouve juste après pour la suite du test.
		$fw = new \FailWatch();

		ContractProductLib::synchronize($eContract, $postedOther);

		$this->assertTrue($fw->ok(), 'un brouillon gèle la liste des produits du contrat : '.json_encode($fw->get()));
		$this->assertEquals(1, ContractProductLib::getByContract($eContract)->count(), 'la ligne survit à une liste qui ne la porte plus, et le refus qui suit ne prouverait rien');

		$this->line($eContract, $eProduct, $eCatalog);

		SubscriptionLib::sign($eSubscription, $this->consent());

		$fw = new \FailWatch();
		$refused = FALSE;

		try {
			ContractProductLib::synchronize($eContract, $postedOther);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'la formule d\'une souscription signée se retire encore du contrat');
		$this->assertTrue($fw->has('ContractProduct::engaged'), 'le retrait d\'une formule engagée est refusé sans remonter son message');

		// Le refus nomme les formules par l'option `names` que lit son message.
		$arguments = [];

		foreach($fw->get() as [, $failName, $failArguments]) {
			$arguments[$failName] = $failArguments;
		}

		$this->assertEquals(['names' => [$eProduct['name']]], $arguments['ContractProduct::engaged'], 'le refus ne nomme pas la formule engagée, et le producteur ne sait pas quelle ligne remettre');
		$this->assertEquals(2, ContractProductLib::getByContract($eContract)->count(), 'le refus a tout de même retiré la ligne, et la souscription signée désigne une formule absente du contrat');

	}

	/**
	 * Seul le bureau ajoute un adhérent à l'AMAP. Le champ d'inscription ne propose donc aucune
	 * ligne « créer ». La route de création se joue derrière pour le
	 * producteur, le référent qu'il a désigné et le bureau : une ligne retirée sur une route encore
	 * ouverte ne retirerait rien.
	 */
	public function testOnlyTheBureauAddsAnAdherent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , ] = $this->scene();

		$eSubscription = SubscriptionLib::getNew($eContract);

		$d = SubscriptionUi::p('customer');

		$this->assertEquals(['contract' => $eContract['id']], ($d->autocompleteBody)(new \util\FormUi(), $eSubscription), 'la complétion demande encore une ligne « créer »');

		$input = [
			'structure' => $eStructureAmap['id'],
			'firstName' => 'Zzrachel'.uniqid(),
			'lastName' => 'Ferrand'
		];

		// `scene()` laisse le producteur connecté.
		[$class] = $this->executePage('amap/customer:doCreate', $input);

		$this->assertEquals(\NotAllowedAction::class, $class, 'le producteur ajoute un adhérent à l\'AMAP');

		$this->customer($eStructureAmap, 'Salarié', $this->getUser($this->userEmployee));

		ReferentLib::create(new Referent([
			'producer' => $eContract['producer'],
			'user' => $this->getUser($this->userEmployee)
		]));

		$this->connect($this->userEmployee);

		[$class] = $this->executePage('amap/customer:doCreate', $input);

		$this->assertEquals(\NotAllowedAction::class, $class, 'le référent désigné ajoute un adhérent à l\'AMAP');

		$this->connect(self::USER);

		[$class, $reason] = $this->executePage('amap/customer:doCreate', $input);

		$this->assertEquals(\ReloadAction::class, $class, 'le bureau n\'ajoute pas d\'adhérent ('.var_export($reason, TRUE).')');

		$eCustomer = \selling\Customer::model()
			->select('id')
			->whereStructure($eStructureAmap)
			->whereFirstName($input['firstName'])
			->get();

		$this->assertTrue($eCustomer->notEmpty(), 'la fiche du bureau n\'existe pas');

		// Le bureau ajoute, le producteur engage : la fiche entre dans la liste des adhérents qu'il
		// peut inscrire.
		$this->connect($this->userProducer);

		$eSubscription = SubscriptionLib::getNew($eContract);

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		$this->assertTrue(
			$eSubscription['cCustomerSubscriber']->offsetExists($eCustomer['id']),
			'la fiche ajoutée par le bureau n\'entre pas dans la liste des adhérents qu\'on peut engager'
		);

	}

	/**
	 * Les trois termes de « Changer de formule », éprouvés un par un, et sur l'écran lui-même.
	 *
	 * Le compte des livrées est le seul que l'écran passe en argument : les deux autres,
	 * `acceptWrite()` et `canWrite()`, restent dans l'élément. Une condition réécrite à l'écran les
	 * perdrait, et la fiche offrirait sur une souscription résiliée un bouton que la route refuse.
	 * C'est arrivé une fois.
	 *
	 * Le test interroge donc le balisage rendu et non l'élément seul : une assertion sur
	 * `assertUpdateProduct()` reste verte quelle que soit la condition écrite dans l'UI, et ne
	 * garderait donc rien de ce que le défaut a traversé.
	 */
	public function testTheProductButtonKeepsTheThreeTermsOfItsRule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Gilles');

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionLib::sign($eSubscription, $this->consent());

		$eStructureProducer = $eContract['producer']['producer'];

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$counts = SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscriptionRead, SubscriptionDistributionLib::getBySubscription($eSubscriptionRead));

		$this->assertEquals(
			0,
			$counts['delivered'],
			'une distribution est déjà livrée, le test n\'isole donc plus le terme qu\'il vise'
		);

		$this->assertTrue(
			$this->offersProductChange($eStructureProducer, $eSubscriptionRead, $counts),
			'une souscription signée dont rien n\'est livré n\'offre pas « Changer de formule »'
		);

		$lastKept = $this->getDeliveryDate($this->nth($cDistribution, 0));

		SubscriptionLib::cancel($eSubscriptionRead, ['endAt' => $lastKept, 'canceledReason' => 'zzTest terme manquant']);

		$eSubscriptionCanceled = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->assertEquals(
			Subscription::CANCELED,
			$eSubscriptionCanceled['status'],
			'la souscription n\'est pas résiliée, le cas du test n\'est donc pas celui qu\'il croit'
		);

		// Le même compte que ci-dessus : la résiliation n'a reculé aucune date, elle a seulement sorti
		// celles qui suivent la dernière prise. C'est `acceptWrite()`, et lui seul, qui doit refuser
		// ici. Si le bouton s'offrait, c'est que le terme a de nouveau disparu de la fiche.
		$this->assertFalse(
			$this->offersProductChange($eStructureProducer, $eSubscriptionCanceled, $counts),
			'« Changer de formule » s\'offre sur une souscription résiliée, dont la route refuse le geste'
		);

		// L'élément dit la même chose que l'écran. Les deux assertions ne se remplacent pas : celle-ci
		// tomberait sur une règle déplacée hors de l'élément, celles du dessus sur une condition
		// réécrite dans l'UI, et le défaut de 10:08 n'était visible que par les secondes.
		$this->assertFalse(
			$eSubscriptionCanceled->assertUpdateProduct($counts['delivered']),
			'l\'élément et l\'en-tête ne refusent plus « Changer de formule » pour la même raison'
		);

	}

	/**
	 * Le retour vers le contrat est porté par l'écran d'inscription et non par son adresse : ouvert
	 * sans `?origin=contract`, le formulaire renvoyait le producteur sur la fiche de l'adhérent, qui
	 * levait faute de client à son nom. La requête est vidée pour que rien ne vienne de l'adresse.
	 */
	public function testTheEnrollFormSendsTheProducerBackToTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , ] = $this->scene();

		$get = $_GET;
		$_GET = [];

		$enrollForm = $this->subscribeForm($eStructureAmap, $eContract, TRUE);
		$subscribeForm = $this->subscribeForm($eStructureAmap, $eContract, FALSE);

		$_GET = $get;

		$this->assertEquals(1, preg_match('/<input[^>]+name="origin"[^>]+value="contract"/', $enrollForm), 'le formulaire du producteur ne poste pas le retour vers le contrat');
		// La sonde qui vient de trouver le champ chez le producteur : elle ne vise pas à côté.
		$this->assertEquals(0, preg_match('/<input[^>]+name="origin"[^>]+value="contract"/', $subscribeForm), 'l\'adhérent qui souscrit est renvoyé vers l\'écran du producteur');

	}

	/**
	 * La carte d'un brouillon porte la date avant laquelle le signer, qui disparaît quand le contrat
	 * n'en fixe aucune ou qu'elle est passée.
	 */
	public function testTheDraftCardCarriesItsDeadline(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['subscriptionEndAt' => $this->day(5)]);

		$eCustomer = $this->customer($eStructureAmap, 'Gaspardine');

		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertTrue($eContract->hasSubscriptionEndAhead(), 'le brouillon n\'a pas d\'échéance avant laquelle le signer, alors que le contrat ferme les souscriptions');

		// CL-37 : un brouillon n'engage personne, donc le compte des engagements l'ignore. Le compteur
		// de l'onglet, lui, le compte : il est posé au-dessus de la liste, qui le montre avec son
		// badge, et deux nombres différents pour la même chose se liraient comme une erreur. Le
		// contrat n'a que ce brouillon, donc le zéro est bien le sien et non l'absence de toute
		// souscription.
		$this->assertEquals(0, SubscriptionLib::countEngagedByContract($eContract), 'le compte des engagements compte un brouillon');
		$this->assertEquals(1, SubscriptionLib::countByContract($eContract), 'le compteur de l\'onglet écarte le brouillon que la liste rend juste dessous');
		$this->assertEquals(1, SubscriptionLib::getByContract($eContract)->count(), 'la liste du contrat a perdu le brouillon en même temps que le compteur');

		// Une clôture vide vaut « pas de clôture » : l'échéance s'en va.
		$this->tune($eContract, ['subscriptionEndAt' => NULL]);

		$this->assertFalse($eContract->hasSubscriptionEndAhead(), 'le brouillon garde une échéance alors que le contrat ne ferme jamais ses souscriptions');

		// Une clôture passée ne laisse aucune date avant laquelle signer.
		$this->tune($eContract, ['subscriptionEndAt' => $this->day(-1)]);

		$this->assertFalse($eContract->hasSubscriptionEndAhead(), 'le brouillon demande de signer avant une date déjà passée');

	}

	/**
	 * Ce que l'accueil de l'AMAP lit sous « Mes contrats » : la liste des engagements qui courent, avec
	 * le nom du contrat, et rien de plus que ce que le bloc écrit.
	 *
	 * Le nom est la raison d'être de cette lecture : sans lui, le bloc ne pourrait qu'écrire un compte,
	 * et un adhérent qui n'a qu'un contrat lirait « 1 contrat en cours » au lieu de son nom.
	 */
	public function testTheHomeDeckReadsTheRunningContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Gaspardine');
		$eCustomerOther = $this->customer($eStructureAmap, 'Gaspard');

		$this->assertTrue(
			SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer)->empty(),
			'un adhérent qui n\'a rien souscrit porte pourtant un engagement'
		);

		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));
		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomerOther, $eProduct, $ePoint, $cDistribution->getIds()));

		$cSubscriptionRunning = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);

		$this->assertEquals(1, $cSubscriptionRunning->count(), 'la lecture ramasse les engagements d\'un autre adhérent du même collectif');
		$this->assertEquals($eContract['name'], $cSubscriptionRunning->first()['contract']['name'], 'le nom du contrat n\'est pas reposé sur la souscription, et le bloc ne peut plus le nommer');
		$this->assertEquals(Subscription::DRAFT, $cSubscriptionRunning->first()['status'], 'l\'état n\'est pas lu, et la bande « à signer » ne saurait plus se compter');

		$this->assertEquals(
			array_keys($cSubscriptionRunning->getArrayCopy()),
			$cSubscriptionRunning->getColumn('id'),
			'la collection n\'est pas indexée par identifiant, et `fillSubscriptionsNextDistribution()` ne retrouverait pas ses souscriptions'
		);

	}

	/**
	 * La fiche du producteur offre-t-elle « Changer de formule » ? Lu dans le balisage de son
	 * en-tête, dont la roue porte le geste, pas déduit.
	 */
	private function offersProductChange(\structure\Structure $eStructureProducer, Subscription $eSubscription, array $countsByDeliveryDate): bool {

		// Aucun changement de formule ne passe par ces décors, ce que la route pose aussi (`$prepareFigures`).
		$eSubscription['eSubscriptionRequestChange'] = new SubscriptionRequest();
		SubscriptionLib::fillPlacesForSign($eSubscription['contract'], new \Collection([$eSubscription]));

		// L'état de la souscription se lit comme la route le lit (`$prepareFigures`).
		SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new \Collection([$eSubscription['id'] => $eSubscription]));

		$head = new SubscriptionUi()->getHeader($eStructureProducer, $eSubscription, $countsByDeliveryDate);

		return str_contains($head, SubscriptionUi::urlUpdateProduct($eSubscription));

	}

	/**
	 * Une souscription tardive compte le contrat entier, et non ce que sa période en laisse : un
	 * contrat de huit distributions dont une est passée s'annonçait à sept. Le minimum de la grille, lui,
	 * se compte sur ce qui reste à prendre, jamais sur le contrat entier.
	 */
	public function testTheLateFormCountsTheContractAndNotWhatIsLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$total = $cDistribution->count();

		// La saison du décor est entièrement à venir : une distribution reculée derrière aujourd'hui,
		// la période du contrat ouverte devant elle pour qu'elle lui appartienne encore, et le prorata
		// suffisent à faire de toute souscription une souscription tardive.
		$this->backdate($this->nth($cDistribution, 0), 7);
		$this->movePeriod($eContract, $this->day(-14), $eContract['endAt']);
		$this->tune($eContract, ['subscriptionLate' => Contract::PRORATA, 'absencesMax' => 2]);

		$eSubscription = SubscriptionLib::getNew($eContract);
		$eSubscription['customer'] = $this->customer($eStructureAmap, 'Éloïse');
		$eSubscription['forOther'] = TRUE;

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		[$cDistributionRemaining, $cDistributionOrderable] = SubscriptionLib::getDistributionsNew($eSubscription);

		$this->assertEquals($total - 1, $cDistributionRemaining->count(), 'le décor ne rend pas une souscription tardive');
		$this->assertEquals($total, SubscriptionLib::getDistributionsTotal($eSubscription), 'l\'écran annonce le jeu que la période de la souscription laisse, pas celui du contrat');

		// Le maximum d'absences vaut entier sur ce qui reste : le minimum que la grille pèse est donc
		// ce qui reste moins lui, et non le contrat entier moins lui.
		$this->assertEquals(
			$total - 3,
			SubscriptionLib::getDistributionsKeptMin($eContract, $cDistributionOrderable),
			'le minimum mélange encore les deux échelles : il se compte sur ce qui reste, pas sur ce que le contrat porte'
		);

	}

	/**
	 * Le miroir du foyer chez le producteur se retrouve, il ne se refabrique pas.
	 *
	 * Le cas est celui d'une AMAP qui saisit ses adhérents à la main : ni compte ni adresse, donc
	 * aucune des deux voies d'identification ne répond, et la troisième créait jusqu'ici sans
	 * chercher. Une fiche de plus chez le producteur à chaque engagement, sans rien à l'écran pour le
	 * dire.
	 *
	 * Le décor n'emprunte rien : il pose l'adhérent, souscrit une fois par le chemin de la page, puis
	 * redemande la résolution seule, ce qui est exactement ce que la seconde souscription ferait sans
	 * dépendre du nombre de souscriptions qu'un contrat tolère.
	 */
	public function testTheProducerKeepsOneSheetPerMemberWithoutAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eCustomer = $this->customer($eStructureAmap, 'Gaëlle');

		$this->assertTrue(
			$eCustomer['user']->empty() and $eCustomer['email'] === NULL,
			'le décor ne pose pas le cas visé : un adhérent qui porte un compte ou une adresse se retrouve par les deux premières voies, et la troisième ne serait jamais atteinte'
		);

		$eSubscription = $this->subscribe(
			$eStructureAmap,
			$eContract,
			$this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds())
		);

		$eSubscriptionSecond = SubscriptionLib::getNew($eContract);
		$eSubscriptionSecond['customer'] = $eCustomer;

		SubscriptionLib::prepareCustomerProducer($eSubscriptionSecond);

		$this->assertEquals(
			$eSubscription['customerProducer']['id'],
			$eSubscriptionSecond['customerProducer']['id'],
			'la seconde résolution rend une autre fiche que la première : le producteur reçoit un doublon du même foyer à chaque engagement'
		);

		$this->assertEquals(
			1,
			\selling\Customer::model()
				->whereStructure($eStructureProducer)
				->whereFirstName('Gaëlle')
				->whereLastName('zzTest G2')
				->count(),
			'le producteur porte plus d\'une fiche pour le même adhérent'
		);

	}

	/**
	 * Le montant ne facture pas une date décochée, quel que soit le régime (R26, piste B), et le
	 * régime ne déplace l'assiette que pour une absence posée après la signature : un report garde le
	 * panier dû, une déduction le retire.
	 *
	 * Les deux régimes sur le même décor : c'est le contrat, et lui seul, qui change entre les
	 * verdicts. Le compteur des dates ne bouge pas d'un régime à l'autre, il compte des dates et non
	 * des paniers.
	 */
	public function testTheAmountFollowsTheAbsenceRegime(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Hélène');

		$dates = $cDistribution->getIds();

		// Deux dates décochées, qui ne sont pas prises.
		array_pop($dates);
		array_pop($dates);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $dates));

		SubscriptionLib::sign($eSubscription, $this->consent());

		foreach([Contract::POSTPONE, Contract::DEDUCT] as $absence) {

			$this->tune($eContract, ['absence' => $absence]);

			$billed = $this->billed($eSubscription);

			$this->assertEquals(
				count($dates),
				$billed,
				'R26 : en régime '.$absence.', le montant facture '.$billed.' paniers pour '.count($dates).' dates prises : les dates décochées sont payées'
			);

		}

		// Deux absences posées après la signature, sur deux dates prises. Écrites sans `absent()` : le
		// panneau demanderait une date d'accueil en report et la refuserait en déduction, alors que ce
		// cas pèse les deux régimes sur les mêmes lignes ; `build()` n'a ici aucun POST à juger.
		$cSubscriptionDistributionAbsent = SubscriptionDistribution::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->whereDistribution('IN', array_slice($dates, 0, 2))
			->getCollection();

		foreach($cSubscriptionDistributionAbsent as $eSubscriptionDistribution) {
			$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
			SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status']);
		}

		$this->assertEquals(
			2,
			SubscriptionDistributionLib::countBySubscription($eSubscription)[SubscriptionDistribution::ABSENT],
			'le décor ne pose pas les deux absences : sans elles les deux régimes donnent le même montant et le verdict ne prouverait rien'
		);

		foreach([[Contract::POSTPONE, count($dates)], [Contract::DEDUCT, count($dates) - 2]] as [$absence, $billedExpected]) {

			$this->tune($eContract, ['absence' => $absence]);

			$billed = $this->billed($eSubscription);

			$this->assertEquals(
				$billedExpected,
				$billed,
				'le montant facture '.$billed.' paniers en régime '.$absence.' au lieu de '.$billedExpected
			);

		}

	}

	/**
	 * Les paniers que facture une souscription, relue comme la page la relit : `build()` a remplacé le
	 * contrat par un élément qui ne porte que son identifiant, et c'est son régime d'absence que le
	 * montant lit. Le prix par panier est vérifié au passage.
	 */
	private function billed(Subscription $eSubscription): int {

		$counts = SubscriptionDistributionLib::countBySubscription($eSubscription);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);

		SubscriptionLib::fillAmounts($eSubscriptionRead, $counts[SubscriptionDistribution::KEPT], $counts[SubscriptionDistribution::ABSENT]);

		$this->assertEquals(
			round($eSubscriptionRead['amountDistribution'] * $eSubscriptionRead['billedDistributions'], 2),
			round($eSubscriptionRead['amount'], 2),
			'le montant ne vaut pas le prix d\'une distribution par les paniers dus'
		);

		return $eSubscriptionRead['billedDistributions'];

	}

	/**
	 * Ce que le formulaire annonce et ce que la signature engage sortent de la même règle : les dates
	 * cochées, dans les deux régimes (R26, piste B). Une date décochée n'est ni payée ni comptée comme
	 * absence.
	 */
	public function testTheFormAnnouncesTheBasisTheSignatureEngages(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Ismaël');

		$dates = $cDistribution->getIds();

		array_pop($dates);
		array_pop($dates);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomer, $eProduct, $ePoint, $dates));

		SubscriptionLib::sign($eSubscription, $this->consent());

		$counts = SubscriptionDistributionLib::countBySubscription($eSubscription);

		foreach([Contract::POSTPONE, Contract::DEDUCT] as $absence) {

			$this->tune($eContract, ['absence' => $absence]);

			$announced = SubscriptionLib::getBilledDistributions($eContract, $counts[SubscriptionDistribution::KEPT], $counts[SubscriptionDistribution::ABSENT]);

			$this->assertEquals(
				count($dates),
				$announced,
				'R26 : en régime '.$absence.', l\'écran annonce '.$announced.' paniers quand l\'engagement en couvre '.count($dates)
			);

			// La somme de la marche « La signature » compte les dates cochées d'office, ni plus ni moins.
			$eSubscriptionNew = $this->subscribeFigures($eStructureAmap, $eContract, TRUE);

			$this->assertEquals(
				$eSubscriptionNew['cDistributionKept']->count(),
				$eSubscriptionNew['billedDistributions'],
				'R26 : en régime '.$absence.', la somme du formulaire ne compte pas les dates cochées'
			);

		}

	}

	/**
	 * Le document d'engagement est une entrée de la roue de l'adhérent, comme il l'est dans celle du
	 * producteur (G10-11, piste B), qui le télécharge.
	 */
	public function testTheMemberEngagementIsAGearEntry(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Hortense'), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		if($this->assertDecorPresent($eSubscriptionRead->assertEngagement(), 'une souscription signée dont l\'engagement se télécharge') === FALSE) {
			return;
		}

		// Aucun changement de formule ne passe par ce décor, ce que la route pose aussi (`$prepareFigures`).
		$eSubscriptionRead['eSubscriptionRequestChange'] = new SubscriptionRequest();
		SubscriptionLib::fillPlacesForSign($eSubscriptionRead['contract'], new \Collection([$eSubscriptionRead]));

		// L'état de la souscription se lit comme la route le lit (`$prepareFigures`).
		SubscriptionRequestLib::fillCancelWaitingBySubscriptions(new \Collection([$eSubscriptionRead['id'] => $eSubscriptionRead]));

		// L'en-tête annonce le prix de la distribution et nomme la formule, ce que la route pose avant
		// de le rendre (`$prepareFigures`, `page/subscription.p.php`).
		SubscriptionLib::fillAmounts($eSubscriptionRead, $cDistribution->count(), 0);
		SubscriptionLib::fillContractProducts(new \Collection([$eSubscriptionRead]));

		$memberSide = $this->memberHeader($eStructureAmap, $eSubscriptionRead);

		$this->assertTrue(str_contains($memberSide, '<a href="'.PdfUi::urlEngagement($eSubscriptionRead).'" data-ajax-download'), 'l\'en-tête de l\'adhérent ne télécharge plus son engagement');

	}

	/**
	 * Un brouillon préparé sur le contrat, dont la période ne part qu'à la n-ième distribution avant
	 * la fin : c'est la souscription tardive, celle dont le minimum se borne à ce qui reste.
	 *
	 * La période se pose sur l'élément et ne se poste pas : `getPropertiesCreate()` ne la porte pas,
	 * et c'est `getNew()` qui la dérive.
	 */
	private function late(\structure\Structure $eStructureAmap, Contract $eContract, \Collection $cDistribution, int $remaining): Subscription {

		$eSubscription = SubscriptionLib::getNew($eContract);

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		$eSubscription['startAt'] = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - $remaining));

		return $eSubscription;

	}

}
?>
