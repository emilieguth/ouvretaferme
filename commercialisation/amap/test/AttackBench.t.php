<?php
namespace amap;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';

/**
 * Le banc d'attaque de `amap` (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge). Ce paquet
 * tient les AMAP avec leurs contrats, leurs distributions, leurs adhésions et leurs souscriptions.
 *
 * A est F1, et tout ce que le banc fabrique lui appartient :
 * - côté producteur, le rattachement de F1 à elle-même (`createProducerOfAmap()`), où l'administrateur de F1 écrit
 *   ses contrats et ses souscriptions (`Producer::canWrite()`, `Contract::canWrite()`) ;
 * - côté collectif, les éléments qui désignent leur structure par `amap` portent F1, dont l'administrateur passe
 *   `canManage()`. Une route qui exige en plus que la structure soit une AMAP (`acceptAmap()`, `isAmap()`) refuse
 *   alors le témoin, et se déclare non jugée, à moins de se rejouer sur F1 passée AMAP (`AMAP_ROUTES`) : l'AMAP du
 *   décor (A1) sort de ce banc, qui ne rejoue que F1 et F2 ;
 * - les routes `->get()` et `->post()` d'une AMAP (`testPosts()`), et les routes d'élément de `AMAP_ROUTES`
 *   (`attackModule()`), se rejouent sur F1 passée AMAP le temps de la méthode (`becomeAmap()`), avec la
 *   configuration et la boutique qu'une AMAP reçoit à sa création : son administrateur en est le bureau, et le témoin
 *   y a une fiche d'adhérent quand la route est celle de l'espace adhérent.
 *
 * Lancement : dev/test package=amap file=AttackBench
 */
class AttackBenchTest extends \catalog\CatalogFixtureTest {

	// Le banc surcharge getInput() pour ses saisies propres et rend la main au trait pour les autres
	use \structure\AttackBenchFixture {
		getInput as getInputOfBench;
	}
	use \structure\AttackBenchSecondFixture;

	/** La raison des routes de rattachement de clients, que l'attaque (b) n'éprouve pas. */
	private const AMAP_PRODUCER_CUSTOMERS = 'les clients d\'une structure productrice administrée par le bureau et qui livre l\'AMAP postée, que `canManage` et `CustomerLinkLib::getStructures()` bornent';

	/** La raison des routes de la configuration, que la page lit par la structure et non par l'identifiant. */
	private const AMAP_CONFIGURATION = 'une configuration par structure (`UNIQUE amap`), lue par l\'AMAP postée (`ConfigurationLib::readByStructure()`) et non par l\'identifiant';

	/**
	 * Les routes de l'AMAP côté collectif, route => champ de l'AMAP : sa configuration (`amap`), les pages du bureau sur
	 * un rattachement (`/ferme/{id}/producteurs/{producer}...`) et l'espace adhérent (`/amap/{id}...`). L'attaque (b)
	 * visée y met F2, passée AMAP le temps du rejeu (`replayAimed()`), dont B tient le bureau et où il a une fiche
	 * d'adhérent : la page cherche l'élément de A parmi ceux de l'AMAP de B.
	 */
	private const AIMED_COLLECTIVE = [
		'amap/configuration:doDeleteCharterFile' => 'amap',
		'amap/configuration:doResumeStart' => 'amap',
		'amap/configuration:doUpdate' => 'amap',
		'amap/configuration:doUpdateCharter' => 'amap',
		'amap/configuration:doUpdateDuties' => 'amap',
		'amap/configuration:doUpdateDutyEmails' => 'amap',
		'amap/configuration:doUpdateDutySettings' => 'amap',
		'amap/configuration:doUpdateFeatures' => 'amap',
		'amap/configuration:doUpdateFormCapacity' => 'amap',
		'amap/configuration:doUpdateFormConfirmDays' => 'amap',
		'amap/configuration:doUpdateFormEmail' => 'amap',
		'amap/configuration:doUpdateFormField' => 'amap',
		'amap/configuration:doUpdateFormWelcome' => 'amap',
		'amap/configuration:doUpdateMembership' => 'amap',
		'amap/configuration:doUpdatePointDefault' => 'amap',
		'amap/configuration:doUpdateRemind' => 'amap',
		'amap/configuration:doUpdateWindow' => 'amap',
		'amap/configuration:doUploadCharterFile' => 'amap',
		'amap/configuration:update' => 'amap',
		'amap/configuration:updateWindow' => 'amap',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/creer' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/creer/calendrier' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/attente' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/bilan' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits' => 'id',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/reglages' => 'id',
		'amap/dashboard:doPostponeStart' => 'amap',
		'amap/producer:/ferme/{id}/producteurs/{producer}' => 'id',
		'amap/subscription:/amap/{id@int}/contrats/souscrire' => 'id',
		'amap/subscription:/amap/{id@int}/contrats/{contract@int}/souscrire' => 'id',
		'amap/subscription:/amap/{id@int}/souscriptions/{subscription@int}' => 'id',
		'amap/subscription:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/inscrire' => 'id',
		'amap/subscription:/ferme/{id}/producteurs/{producer}/souscriptions/{subscription@int}' => 'id',
		'amap/subscription:doSubscribeSelection' => 'id',
		'amap/home:doUpdateRemindPayment' => 'id',
	];

	/** La sélection de contrats, que la page filtre en silence (`isRefusedAimedResponse()`). */
	private const AIMED_SELECTION = 'amap/subscription:/amap/{id@int}/contrats/souscrire';

	const PAGES = ['commercialisation/amap/page'];

	const MODULES = [
		Configuration::class,
		Contract::class,
		ContractProduct::class,
		ContractWaiting::class,
		Distribution::class,
		Duty::class,
		Membership::class,
		MembershipRequest::class,
		Producer::class,
		Referent::class,
		Subscription::class,
		SubscriptionDistribution::class,
		SubscriptionInvitation::class,
		SubscriptionPayment::class,
		SubscriptionRequest::class,
		Volunteer::class,
		\selling\Customer::class,
		\structure\Structure::class,
		\website\Website::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [
		'amap/contract:doUpdatePeriod' => 'contractHeld',
		'amap/contract:doUpdateSettings' => 'contractOfAmap',
		'amap/contract:doUpdateRule' => 'contractOfAmap',
		'amap/contract:doPublish' => 'contractDraftOfAmap',
		'amap/contract:doArchive' => 'contractOfAmap',
		'amap/contract:doDuplicate' => 'contractOfAmap',
		'amap/contract:doRenew' => 'contractOfAmap',
		'amap/contract:doRemindRenewals' => 'contractOfAmap',
		'amap/contract:doDelete' => 'contractDraftOfAmap',
		'amap/contract:doCreateProduct' => 'contractOfAmap',
		'amap/contract:doCreateNewProduct' => 'contractOfAmap',
		'amap/contract:doUpdateProducts' => 'contractOfAmap',
		'amap/contract:doUpdatePayment' => 'contractOfAmap',
		'amap/contract:updateRule' => 'contractOfAmap',
		'amap/contract:exportBalance' => 'contractArchivedOfAmap',
		'amap/contract:archive' => 'contractOfAmap',
		'amap/contract:duplicate' => 'contractOfAmap',
		'amap/contract:getDuplicateTerms' => 'contractOfAmap',
		'amap/contract:renew' => 'contractOfAmap',
		'amap/contract:createProduct' => 'contractOfAmap',
		'amap/contract:createProductPrice' => 'contractOfAmap',
		'amap/contract:queryProduct' => 'contractOfAmap',
		'amap/contract:createProductIngredient' => 'contractOfAmap',
		'amap/contractWaiting:doOffer' => 'contractWaitingListedOfAmap',
		'amap/subscription:doRemindRenewal' => 'subscriptionOfAmap',
		'amap/subscription:doReinviteRenewal' => 'subscriptionOfAmap',
		'amap/subscription:doDeclineRenewal' => 'subscriptionOfAmap',
		'amap/subscription:doUpdateProduct' => 'subscriptionOfAmap',
		'amap/subscription:doUpdateSecond' => 'subscriptionSignedOfAmap',
		'amap/subscription:doLeaveShare' => 'subscriptionSharedOfAmap',
		'amap/subscription:doDismissShareLeft' => 'subscriptionShareLeftOfAmap',
		'amap/subscription:doUpdatePayment' => 'subscriptionOfAmap',
		'amap/subscription:doCancel' => 'subscriptionSignedOfAmap',
		'amap/subscription:doUpdateOrder' => 'subscriptionOrderOfAmap',
		'amap/subscription:doDelete' => 'subscriptionOfAmap',
		'amap/subscription:sign' => 'subscriptionSignableOfAmap',
		'amap/subscription:doSign' => 'subscriptionSignableOfAmap',
		'amap/subscription:updateProduct' => 'subscriptionOfAmap',
		'amap/subscription:updateSecond' => 'subscriptionSignedOfAmap',
		'amap/subscription:updatePayment' => 'subscriptionOfAmap',
		'amap/subscription:cancel' => 'subscriptionOfAmap',
		'amap/subscription:plannedOrder' => 'subscriptionOrderOfAmap',
		'amap/subscription:engagement' => 'subscriptionSignedOfAmap',
		'amap/distribution:doRestoreCollection' => 'distributionCanceled',
		'amap/distribution:postpone' => 'distributionHeldOfAmap',
		'amap/distribution:doPostpone' => 'distributionHeldOfAmap',
		'amap/customer:doRestore' => 'customerRetired',
		'amap/customer:doInviteCollection' => 'customerInvitable',
		'amap/contractWaiting:doLeave' => 'contractWaitingOwn',
		'amap/contractWaiting:doDecline' => 'contractWaitingOffered',
		'amap/subscriptionInvitation:doCancel' => 'subscriptionInvitationOwn',
		'amap/subscriptionRequest:doWithdraw' => 'subscriptionRequestOwn',
		'amap/producer:doRequestManage' => 'producerManageNoneOfAmap',
		'amap/producer:doRemoveManage' => 'producerManageGrantedOfAmap',
		'amap/producer:doCancelManage' => 'producerManageRequestedOfAmap',
		'amap/producer:doRemindManage' => 'producerManageRequestedOfAmap',
		'amap/producer:archive' => 'producerOfAmap',
		'amap/producer:leave' => 'producerOfAmap',
		'amap/producer:doArchive' => 'producerOfAmap',
		'amap/producer:doRestore' => 'producerArchivedOfAmap',
		'amap/producer:updateHolder' => 'producerDated',
		'amap/producer:getDatesCalendar' => 'producerDated',
		'amap/producer:doUpdateHolder' => 'producerDated',
		'amap/subscriptionPayment:history' => 'producerWallet',
		'amap/wallet:credit' => 'producerWallet',
		'amap/wallet:doCredit' => 'producerWallet',
		'amap/subscriptionRequest:refuse' => 'subscriptionRequestServed',
		'amap/subscriptionRequest:doAccept' => 'subscriptionRequestServedOfAmap',
		'amap/referent:doDelete' => 'referentOfAmap',
		'amap/referent:doDeleteCollection' => 'referentOfAmap',
		'amap/subscriptionPayment:pdf' => 'producerPaymentOfAmap',
	];

	/**
	 * La feuille se lit sur la structure de l'adresse et sur la distribution qu'elle nomme, les pages du collectif sur le
	 * rattachement, le contrat et la souscription qu'elles nomment dans l'AMAP, et la configuration sur l'AMAP postée
	 * (`amap`), pas sur son identifiant ; trois de ses gestes postent la valeur que leur construction exige, sans quoi
	 * l'échec de la saisie précéderait la lecture de la ligne que la page charge (`judgeAimedOwn()`). Celles du
	 * producteur nomment le rattachement de F1 (`amap` dans l'adresse,
	 * `producer` posté) et une date qu'il tient, que ses fabriques couvrent d'un contrat ouvert ou d'une souscription
	 * servie selon ce que le geste lit. Les gestes de la feuille postent `origin=producer`, sans quoi ils se liraient au
	 * bureau, F1 étant sa propre AMAP : le témoin passe par la branche du producteur (`sheet.p.php`, `$load`).
	 * `sheet:credit` ne poste pas `origin` et se lit au bureau : sa branche du producteur reste sans témoin.
	 */
	const INPUTS = [
		'amap/subscriptionRequest:doCreate' => ['type' => SubscriptionRequest::STOP],
		'amap/sheet:/ferme/{id}/distributions/{distribution@int}/feuille' => ['distribution' => Distribution::class],
		'amap/sheet:pdf' => ['distribution' => Distribution::class],
		'amap/sheet:credit' => ['distribution' => 'distributionWalletOfAmap', 'producer' => 'producerOfAmap', 'subscription' => 'subscriptionServedOfAmap'],
		'amap/subscription:/amap/{id@int}/contrats/souscrire' => ['selection' => 'contractsOfAmap'],
		'amap/subscription:/amap/{id@int}/contrats/{contract@int}/souscrire' => ['contract' => 'contractOverOfAmap'],
		'amap/subscription:/amap/{id@int}/souscriptions/{subscription@int}' => ['subscription' => 'subscriptionOfAdherent'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats' => ['producer' => 'producerOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/creer' => ['producer' => 'producerOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/creer/calendrier' => ['producer' => 'producerHeldOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}' => ['producer' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions' => ['producer' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits' => ['producer' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/attente' => ['producer' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/reglages' => ['producer' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/bilan' => ['producer' => 'producerOfAmap', 'contract' => 'contractArchivedOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats' => ['amap' => 'producerOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/creer' => ['amap' => 'producerHeldOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/creer/calendrier' => ['amap' => 'producerHeldOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}' => ['amap' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions' => ['amap' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits' => ['amap' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente' => ['amap' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages' => ['amap' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/bilan' => ['amap' => 'producerOfAmap', 'contract' => 'contractArchivedOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/type' => ['amap' => 'producerOfAmap', 'contract' => 'contractDraftOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/periode' => ['amap' => 'producerOfAmap', 'contract' => 'contractDraftOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglement' => ['amap' => 'producerOfAmap', 'contract' => 'contractDraftOfAmap'],
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier' => ['amap' => 'producerOfAmap', 'contract' => 'contractDraftOfAmap'],
		'amap/index:/ferme/{id}/amap/{amap}' => ['amap' => 'producerOfAmap'],
		'amap/index:/ferme/{id}/amap/{amap}/retrait' => ['amap' => 'producerOfAmap'],
		'amap/index:/ferme/{id}/amap/{amap}/reglements' => ['amap' => 'producerOfAmap'],
		'amap/index:heldDeck' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:heldSales' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:createSales' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:doCreateSales' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:cancelDelivery' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:doCancelDelivery' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:postponeDelivery' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:doPostponeDelivery' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:content' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:doContent' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/index:doUpdateContentQuantities' => ['producer' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/sheet:/ferme/{id}/amap/{amap}/distributions/{distribution@int}/feuille' => ['amap' => 'producerOfAmap', 'distribution' => 'distributionHeldOfAmap'],
		'amap/sheet:doCollect' => ['origin' => 'producer', 'distribution' => 'distributionServedOfAmap', 'producer' => 'producerOfAmap', 'subscription' => 'subscriptionServedOfAmap'],
		'amap/sheet:doCollectCancel' => ['origin' => 'producer', 'distribution' => 'distributionServedOfAmap', 'producer' => 'producerOfAmap', 'subscription' => 'subscriptionServedOfAmap'],
		'amap/sheet:doCredit' => ['origin' => 'producer', 'distribution' => 'distributionWalletOfAmap', 'producer' => 'producerOfAmap', 'subscription' => 'subscriptionServedOfAmap'],
		'amap/sheet:doPay' => ['origin' => 'producer', 'distribution' => 'distributionServedOfAmap', 'producer' => 'producerOfAmap', 'subscription' => 'subscriptionServedOfAmap'],
		'amap/subscription:/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire' => ['amap' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/subscription:/ferme/{id}/amap/{amap}/souscriptions/{subscription@int}' => ['amap' => 'producerOfAmap', 'subscription' => 'subscriptionOfAmap'],
		'amap/subscriptionPayment:/ferme/{id}/amap/{amap}/reglements/echeances/{date}' => ['amap' => 'producerPaymentOfAmap', 'date' => 'today'],
		'amap/producer:/ferme/{id}/producteurs/{producer}' => ['producer' => 'producerOfAmap'],
		'amap/subscription:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/inscrire' => ['producer' => 'producerOfAmap', 'contract' => 'contractOfAmap'],
		'amap/subscription:/ferme/{id}/producteurs/{producer}/souscriptions/{subscription@int}' => ['producer' => 'producerOfAmap', 'subscription' => 'subscriptionOfAmap'],
		'amap/configuration:doDeleteCharterFile' => ['amap' => 'amap'],
		'amap/configuration:doResumeStart' => ['amap' => 'amap'],
		'amap/configuration:doUpdate' => ['amap' => 'amap'],
		'amap/configuration:doUpdateCharter' => ['amap' => 'amap'],
		'amap/configuration:doUpdateDuties' => ['amap' => 'amap'],
		'amap/configuration:doUpdateDutyEmails' => ['amap' => 'amap'],
		'amap/configuration:doUpdateDutySettings' => ['amap' => 'amap', 'dutyMode' => Configuration::FREE],
		'amap/configuration:doUpdateFeatures' => ['amap' => 'amap', 'feature' => 'shop', 'value' => '1'],
		'amap/configuration:doUpdateFormCapacity' => ['amap' => 'amap'],
		'amap/configuration:doUpdateFormConfirmDays' => ['amap' => 'amap', 'formConfirmDays' => '7'],
		'amap/configuration:doUpdateFormEmail' => ['amap' => 'amap'],
		'amap/configuration:doUpdateFormField' => ['amap' => 'amap'],
		'amap/configuration:doUpdateFormWelcome' => ['amap' => 'amap'],
		'amap/configuration:doUpdateMembership' => ['amap' => 'amap'],
		'amap/configuration:doUpdatePointDefault' => ['amap' => 'amap'],
		'amap/configuration:doUpdateRemind' => ['amap' => 'amap'],
		'amap/configuration:doUpdateWindow' => ['amap' => 'amap'],
		'amap/configuration:doUploadCharterFile' => ['amap' => 'amap'],
		'amap/configuration:update' => ['amap' => 'amap'],
		'amap/configuration:updateWindow' => ['amap' => 'amap'],
		'amap/dashboard:doPostponeStart' => ['amap' => 'amap'],
		'amap/contract:doUpdateRule' => ['rule' => ContractLib::RULE_ENGAGEMENT],
		'amap/contract:updateRule' => ['rule' => ContractLib::RULE_ENGAGEMENT],
		'amap/contract:createProductIngredient' => ['product' => 'productOfStructure'],
		'amap/contract:doRenew' => ['from' => 'contractRenewSourceOfAmap'],
		'amap/distribution:getCollectionCalendar' => ['periodStart' => 'today', 'periodEnd' => 'monthLater'],
		'amap/distribution:getUpdateCalendar' => ['periodStart' => 'today', 'periodEnd' => 'monthLater'],
		'amap/subscription:doSubscribeSelection' => ['contract' => 'contractsOfAmap'],
		'amap/home:doUpdateRemindPayment' => ['subscription' => 'subscriptionSignedOfAdherent'],
		'amap/producer:getDatesCalendar' => ['datesFrequency' => \series\Repeat::W1, 'datesStartAt' => 'today', 'datesEndAt' => 'monthLater'],
		'amap/producer:doUpdateHolder' => ['datesFrequency' => \series\Repeat::W1, 'datesStartAt' => 'today', 'datesEndAt' => 'monthLater'],
		'amap/subscriptionPayment:history' => ['customer' => 'customerWallet'],
		'amap/wallet:credit' => ['customer' => 'customerWallet'],
		'amap/wallet:doCredit' => ['customer' => 'customerWallet'],
		'amap/subscriptionPayment:payCollection' => ['dueAt' => 'today'],
		'amap/subscriptionPayment:doPayCollection' => ['dueAt' => 'today'],
		'amap/subscriptionPayment:pdf' => ['date' => 'today'],
		'amap/customerLink:weigh' => ['customers' => 'customerOfDelivering'],
		'amap/customerLink:doCreate' => ['customers' => 'customerOfDelivering'],
	];

	/**
	 * Les routes `->post()` rejouées sur F1 passée AMAP (`testPosts()`), route => [élément, champ qui le désigne].
	 * Celles qu'ouvre l'AMAP postée (`amap`) ou l'adresse (`id`) ne lisent pas `structure` : l'attaque (b) y rejoue
	 * (a) et n'éprouve aucune frontière de plus. Les producteurs postés à `referent:doCreateCollection` sont bornés à
	 * l'AMAP ouverte (`validateProperty('amap')`). Les routes de l'adhérent (`doSubscribe`, `planned`,
	 * `plannedSelection`, `doSubscribeSelection`, `doDeclineContinuation`, les bascules de Mes e-mails (`home:doUpdate…`), et `subscription:query` pour qui ne lit
	 * pas le contrat) passent par la fiche du compte connecté dans l'AMAP : B, qui n'en a pas, s'arrête à cette
	 * porte, comme un adhérent d'une autre AMAP. Leur borne propre (contrats publics de l'AMAP, contrat ouvert à la
	 * souscription, fiche de l'adhérent) demanderait un attaquant adhérent de l'AMAP elle-même.
	 */
	const POSTS = [
		'amap/contract:doCreate' => ['producerOfAmap', 'producer'],
		'amap/customer:doCreate' => ['amap', 'structure'],
		'amap/customerLink:weigh' => ['amapDelivered', 'structure'],
		'amap/customerLink:doCreate' => ['amapDelivered', 'structure'],
		'amap/distribution:doCreateCollection' => ['amap', 'amap'],
		'amap/distribution:doUpdateDates' => ['amap', 'amap'],
		'amap/membership:doCreate' => ['amap', 'amap'],
		'amap/referent:query' => ['producerOfAmap', 'producer'],
		'amap/referent:queryCollection' => ['amap', 'amap'],
		'amap/referent:doCreateCollection' => ['amap', 'amap'],
		'amap/subscription:doSubscribe' => ['contractOfAdherent', 'contract'],
		'amap/subscription:doSignCreate' => ['contractOfAmap', 'contract'],
		'amap/subscription:doSubscribeSelection' => ['amapAdherent', 'id'],
		'amap/subscription:doDeclineContinuation' => ['amapAdherent', 'id'],
		'amap/home:doUpdateRemindDistribution' => ['amapAdherent', 'id'],
		'amap/home:doUpdateRemindPayment' => ['amapAdherent', 'id'],
		'amap/home:doUpdateOptIn' => ['amapAdherentEmail', 'id'],
		'amap/subscription:query' => ['contractOfAmap', 'contract'],
		'amap/subscription:planned' => ['contractOfAdherent', 'contract'],
		'amap/subscription:plannedSelection' => ['contractOfAdherent', 'section'],
		'amap/subscription:plannedEnroll' => ['contractOfAmap', 'contract'],
		'amap/subscription:checkCustomer' => ['contractOfAmap', 'contract'],
		'amap/subscriptionPayment:doPayCollection' => [SubscriptionPayment::class, 'ids'],
		'amap/subscriptionPayment:doReceiveChecks' => [Subscription::class, 'subscription'],
		'amap/subscriptionPayment:doRemindChecks' => ['producerOfAmap', 'producer'],
		'amap/volunteer:query' => [Duty::class, 'duty'],
	];

	const ATTACK_A_ONLY = [
		'amap/customerLink:create' => self::AMAP_PRODUCER_CUSTOMERS,
		'amap/customerLink:weigh' => self::AMAP_PRODUCER_CUSTOMERS,
		'amap/customerLink:doCreate' => self::AMAP_PRODUCER_CUSTOMERS,
		'amap/customer:doCreate' => 'l\'adhérent neuf de l\'AMAP postée, que `canManage` et `acceptAmapCreate` bornent',
	];

	/** Les routes `->get()` qui ne désignent aucun élément qu'une autre structure puisse attaquer. */
	const EXCEPTIONS = [
		'amap/admin/index:index' => 'la liste de toutes les AMAP, fermée par `validateSuper()` à qui n\'est pas de l\'équipe : aucun élément désigné',
		'amap/configuration:/amap/{id@int}/charte' => 'page publique d\'une AMAP : sa charte, servie sans connexion au foyer qui va adhérer',
		'amap/configuration:/amap/{id@int}/charte/pdf' => 'page publique d\'une AMAP : le fichier de sa charte, servi sans connexion comme la page',
		'amap/home:/amap/{id@int}/collectif-ferme' => 'page publique d\'une AMAP : ce que lit qui suit un lien vers un collectif fermé, servie sans connexion',
		'amap/membershipRequest:/amap/{id@int}/adherer' => 'page publique d\'une AMAP : le formulaire d\'adhésion, servi sans connexion',
		'amap/membershipRequest:/amap/{id@int}/entrer' => 'page publique d\'une AMAP pour tout compte connecté : l\'entrée de l\'espace adhérent, qui ne lit que la fiche, l\'invitation et la demande du compte connecté, et ce que montre le formulaire public',
		'amap/membershipRequest:/amap/{id@int}/adherer/confirmer' => 'jeton ou référence signée : la demande se lit par le jeton de l\'e-mail de confirmation (`token`), dans l\'AMAP de l\'adresse',
		'amap/subscription:/amap/{id@int}/rappels/arreter' => 'jeton ou référence signée : la fiche se lit par la clé du pied des rappels (`key`), dans l\'AMAP de l\'adresse',
		'amap/subscriptionInvitation:/amap/{id@int}/partager' => 'jeton ou référence signée : l\'invitation se lit par le jeton de l\'e-mail de partage (`token`), dans l\'AMAP de l\'adresse',
		'amap/membershipRequest:/amap/{id@int}/adherer/:doCreate' => 'page publique d\'une AMAP : l\'envoi du formulaire d\'adhésion, ouvert à tout compte comme à tout visiteur, où chacun dépose sa propre demande dans l\'AMAP de l\'adresse, sous `acceptCreate` qui juge l\'état du collectif',
	];

	const OUTSIDE = [
		'Page publique d\'une AMAP, sans élément désigné : le renvoi ne lit que la demande d\'adhésion de la session (`MembershipRequestLib::getBySession()`), dans l\'AMAP de l\'adresse' => [
			'amap/membershipRequest:/amap/{id@int}/adherer/:doResend',
		],
		'Jeton ou référence signée, sans élément désigné : l\'invitation se lit par le jeton de l\'e-mail de partage (`token`), la souscription ou la fiche par la clé du pied des rappels (`key`), dans l\'AMAP de l\'adresse, comme les pages qui les servent en `EXCEPTIONS`' => [
			'amap/subscription:doUnsubscribe',
			'amap/subscription:doResubscribe',
			'amap/subscription:doStopDistribution',
			'amap/subscription:doResumeDistribution',
			'amap/subscriptionInvitation:/amap/{id@int}/partager/:doAccept',
			'amap/subscriptionInvitation:/amap/{id@int}/partager/:doAsk',
			'amap/subscriptionInvitation:/amap/{id@int}/partager/:doDecline',
		],
	];

	/**
	 * Les routes d'élément qui ne se jouent que dans une AMAP, rejouées sur F1 passée AMAP (`attackModule()`). Celles de
	 * la structure désignent F1 par `id` et ne lisent pas `structure` : l'attaque (b) y rejoue (a). Celles de la
	 * configuration, des dates, des permanences, des cotisations et des adhérents ouvrent l'AMAP postée (`amap`) ou celle
	 * de l'élément (`DistributionLib::connectAmap()`), pas la structure postée, et les gestes de lot sur les adhérents
	 * s'arrêtent au droit sur chaque fiche (`canWrite`) : là aussi (b) rejoue (a). Le rattachement, le contrat ou la
	 * souscription qu'elles nomment en plus (`producer`, `contract`, `subscription`) sont ceux de l'AMAP, et B s'arrête
	 * avant eux, au droit sur F1 : leur borne propre, la lecture dans l'AMAP de l'adresse, demanderait un attaquant
	 * bureau d'une autre AMAP qui désigne ceux de A. Les gestes sur un contrat ou une souscription de l'AMAP (`ELEMENTS`)
	 * lisent leur élément par `ProducerLib::readByElement()`, qui ouvre l'AMAP du rattachement et non la structure
	 * postée : (b) y rejoue (a). Leur rattachement rattache F1 à elle-même : le témoin les passe par l'un ou l'autre côté.
	 * Les gestes du bureau sur ce rattachement (gestion des contrats par l'AMAP, retrait, réactivation, retrait d'un
	 * référent) s'y lisent de même, et la feuille de distribution, le pointage des échéances et les aperçus du site
	 * imprimés ou lus dans l'AMAP y atteignent leur rendu. Les pages du producteur dans l'AMAP (`/ferme/{id}/amap/{amap}`, ses contrats,
	 * ses dates, leur contenu et leur feuille) cherchent le rattachement de l'adresse parmi ceux de la structure
	 * (`ProducerLib::getMemorizedByProducer()`), puis la date parmi celles qu'il tient : l'attaque (b) les ouvre sur F2
	 * (`getStructureFields()`), dont B passe les droits, et le rattachement de F1 n'y est pas.
	 *
	 * Les réponses à une demande d'adhésion lisent la demande par son identifiant et la jugent sur son AMAP, sans lire
	 * `structure` : (b) y rejoue (a).
	 */
	const AMAP_ROUTES = [
		'amap/configuration:/ferme/{id}/configuration/fonctionnalites',
		'amap/configuration:/ferme/{id}/configuration/charte',
		'amap/configuration:/ferme/{id}/configuration/cotisation',
		'amap/configuration:/ferme/{id}/configuration/formulaire',
		'amap/configuration:/ferme/{id}/configuration/rappels',
		'amap/configuration:/ferme/{id}/configuration/permanences',
		'amap/configuration:update',
		'amap/configuration:updateWindow',
		'amap/configuration:doUpdate',
		'amap/configuration:doUpdatePointDefault',
		'amap/configuration:doUpdateMembership',
		'amap/configuration:doUpdateDuties',
		'amap/configuration:doUpdateWindow',
		'amap/configuration:doUpdateDutySettings',
		'amap/configuration:doUpdateDutyEmails',
		'amap/configuration:doUpdateRemind',
		'amap/configuration:doUpdateFormField',
		'amap/configuration:doUpdateFormEmail',
		'amap/configuration:doUpdateFormCapacity',
		'amap/configuration:doUpdateFormConfirmDays',
		'amap/configuration:doUpdateFormWelcome',
		'amap/configuration:doUpdateCharter',
		'amap/configuration:doUploadCharterFile',
		'amap/configuration:doDeleteCharterFile',
		'amap/configuration:doUpdateFeatures',
		'amap/configuration:doResumeStart',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/creer',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/creer/calendrier',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/bilan',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/type',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/periode',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglement',
		'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/creer',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/creer/calendrier',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/attente',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/reglages',
		'amap/contract:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/bilan',
		'amap/contract:/ferme/{id}/producteurs/contrats',
		'amap/contract:doUpdateSettings',
		'amap/contract:doUpdateRule',
		'amap/contract:doPublish',
		'amap/contract:doArchive',
		'amap/contract:doDuplicate',
		'amap/contract:doRenew',
		'amap/contract:doRemindRenewals',
		'amap/contract:doDelete',
		'amap/contract:doCreateProduct',
		'amap/contract:doCreateNewProduct',
		'amap/contract:doUpdateProducts',
		'amap/contract:doUpdatePayment',
		'amap/contract:updateRule',
		'amap/contract:exportBalance',
		'amap/contract:archive',
		'amap/contract:duplicate',
		'amap/contract:getDuplicateTerms',
		'amap/contract:renew',
		'amap/contract:createProduct',
		'amap/contract:createProductPrice',
		'amap/contract:queryProduct',
		'amap/contract:createProductIngredient',
		'amap/contractWaiting:doOffer',
		'amap/csv:exportCustomers',
		'amap/csv:exportBalance',
		'amap/csv:exportDeliveries',
		'amap/csv:period',
		'amap/csv:exportPeriod',
		'amap/customer:/ferme/{id}/adherents',
		'amap/customer:/adherent/{id}',
		'amap/customer:update',
		'amap/customer:retire',
		'amap/customer:doUpdate',
		'amap/customer:doUpdateEmail',
		'amap/customer:doUpdatePhone',
		'amap/customer:doRetire',
		'amap/customer:doRestore',
		'amap/customer:doExemptDuties',
		'amap/customer:doUnexemptDuties',
		'amap/customer:doInviteCollection',
		'amap/customer:doRenewCollection',
		'amap/customer:doPayMembershipCollection',
		'amap/customer:doUpdateMembershipMethodCollection',
		'amap/customer:doCreateMembershipCollection',
		'amap/customer:doRetireCollection',
		'amap/dashboard:/ferme/{id}/tableau-de-bord',
		'amap/dashboard:doPostponeStart',
		'amap/distribution:/ferme/{id}/distributions',
		'amap/distribution:update',
		'amap/distribution:cancel',
		'amap/distribution:postpone',
		'amap/distribution:doPostpone',
		'amap/distribution:doUpdate',
		'amap/distribution:updateHolders',
		'amap/distribution:doUpdateHolders',
		'amap/distribution:doUpdateSlotCollection',
		'amap/distribution:doCancelCollection',
		'amap/distribution:doRestoreCollection',
		'amap/duty:/ferme/{id}/permanences',
		'amap/duty:update',
		'amap/duty:doUpdate',
		'amap/duty:doDelete',
		'amap/index:/ferme/{id}/amap/{amap}',
		'amap/index:/ferme/{id}/amap/{amap}/retrait',
		'amap/index:/ferme/{id}/amap/{amap}/reglements',
		'amap/index:heldDeck',
		'amap/index:heldSales',
		'amap/index:createSales',
		'amap/index:doCreateSales',
		'amap/index:cancelDelivery',
		'amap/index:doCancelDelivery',
		'amap/index:postponeDelivery',
		'amap/index:doPostponeDelivery',
		'amap/index:content',
		'amap/index:doContent',
		'amap/index:doUpdateContentQuantities',
		'amap/membership:/ferme/{id}/cotisations',
		'amap/membership:update',
		'amap/membership:doUpdate',
		'amap/membership:doDelete',
		'amap/membershipRequest:/ferme/{id}/demandes',
		'amap/membershipRequest:accept',
		'amap/membershipRequest:refuse',
		'amap/membershipRequest:doAccept',
		'amap/membershipRequest:doRefuse',
		'amap/membershipRequest:doAcceptCollection',
		'amap/membershipRequest:doRefuseCollection',
		'amap/producer:/ferme/{id}/producteurs',
		'amap/producer:/ferme/{id}/producteurs/{producer}',
		'amap/producer:doRequestManage',
		'amap/producer:doRemoveManage',
		'amap/producer:doCancelManage',
		'amap/producer:doRemindManage',
		'amap/producer:archive',
		'amap/producer:leave',
		'amap/producer:doArchive',
		'amap/producer:doRestore',
		'amap/referent:/ferme/{id}/referents',
		'amap/referent:doDelete',
		'amap/referent:doDeleteCollection',
		'amap/review:/ferme/{id}/bilan',
		'amap/review:pdf',
		'amap/review:period',
		'amap/review:doPeriod',
		'amap/sheet:/ferme/{id}/distributions/{distribution@int}/feuille',
		'amap/sheet:/ferme/{id}/amap/{amap}/distributions/{distribution@int}/feuille',
		'amap/sheet:doCollect',
		'amap/sheet:doCollectCancel',
		'amap/sheet:doCredit',
		'amap/sheet:doPay',
		'amap/sheet:credit',
		'amap/sheet:pdf',
		'amap/subscription:/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire',
		'amap/subscription:/ferme/{id}/amap/{amap}/souscriptions/{subscription@int}',
		'amap/subscription:/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/inscrire',
		'amap/subscription:/ferme/{id}/producteurs/{producer}/souscriptions/{subscription@int}',
		'amap/subscription:doRemindRenewal',
		'amap/subscription:doReinviteRenewal',
		'amap/subscription:doDeclineRenewal',
		'amap/subscription:doUpdateProduct',
		'amap/subscription:doUpdateSecond',
		'amap/subscription:doLeaveShare',
		'amap/subscription:doDismissShareLeft',
		'amap/subscription:doUpdatePayment',
		'amap/subscription:doCancel',
		'amap/subscription:doUpdateOrder',
		'amap/subscription:doDelete',
		'amap/subscription:sign',
		'amap/subscription:doSign',
		'amap/subscription:updateProduct',
		'amap/subscription:updateSecond',
		'amap/subscription:updatePayment',
		'amap/subscription:cancel',
		'amap/subscription:plannedOrder',
		'amap/subscription:engagement',
		'amap/subscriptionPayment:/ferme/{id}/amap/{amap}/reglements/echeances/{date}',
		'amap/subscriptionPayment:/ferme/{id}/cagnottes-adherents',
		'amap/subscriptionPayment:pdf',
		'amap/subscriptionRequest:doAccept',
		'amap/volunteer:doDelete',
		'amap/website:producers',
		'amap/website:distributions',
		'amap/website:membership',
	];

	const BREACHES = [];

	/** Les routes dont le témoin est refusé, route => la raison : le refus fait à B n'y prouve rien. */
	const UNJUDGED = [
		'amap/contractWaiting:doCreate' => 'acceptCreate : la liste d\'attente ne s\'ouvre que sur un contrat complet (placesLeft à zéro) et ouvert à la souscription (SubscriptionLib::getSubscribableByAmap()), que le contrat du banc, publié sans places ni dates, n\'est pas',
		'amap/subscriptionRequest:doCreate' => 'acceptStop : l\'arrêt demande une prochaine distribution de la souscription (eDistributionFirst), que le contrat du banc, publié sans dates, n\'a pas',
	];

	/** La souscription servie à la dernière date fabriquée par `createDistributionServedOfAmap()`. */
	private Subscription $eSubscriptionServed;

	/** La fiche de l'adhérent réglé par la cagnotte du dernier rattachement fabriqué par `createProducerWallet()`. */
	private \selling\Customer $eCustomerWallet;

	/** Le contrat de l'AMAP de B que la sélection de contrats garde (`replayAimed()`). */
	private Contract $eContractAttacker;

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les créations sous un élément de l'AMAP : une place en liste d'attente sur un contrat ouvert à l'adhérent, une
	 * permanence sur une distribution, un référent sur un rattachement, une souscription sur un contrat, une invitation
	 * ou une demande de partage sur une souscription de l'adhérent, un bénévole sur une permanence. L'adhésion publique,
	 * désignée par l'AMAP de l'adresse, est dans `EXCEPTIONS`.
	 */
	protected static function getCreateRoutes(): array {
		return [
			'amap/contractWaiting:doCreate' => ['contractOfAdherent', 'contract'],
			'amap/duty:doCreate' => [Distribution::class, 'distribution'],
			'amap/referent:doCreate' => ['producerOfAmap', 'producer'],
			'amap/subscription:doCreate' => ['contractOfAmap', 'contract'],
			'amap/subscriptionInvitation:doCreate' => ['subscriptionSignedOfAdherent', 'subscription'],
			'amap/subscriptionRequest:doCreate' => ['subscriptionSignedOfAdherent', 'subscription'],
			'amap/volunteer:doCreate' => [Duty::class, 'duty'],
			'amap/membershipRequest:/amap/{id@int}/adherer/:doCreate' => ['amap', 'id'],
		];
	}

	/**
	 * Les pages du producteur dans l'AMAP (`/ferme/{id}/amap/{amap}/...`) : `id` nomme la structure qui livre, F1, et
	 * `amap` l'AMAP où elle est rattachée. L'attaque (b) met F2 dans `id`, dont B passe les droits ; la page cherche
	 * alors le rattachement de l'AMAP de F1 parmi ceux de F2 (`ProducerLib::getMemorizedByProducer()`) et doit le
	 * refuser, ou refuser la date de F1 que la feuille désigne. Puis les routes de l'AMAP côté collectif
	 * (`AIMED_COLLECTIVE`).
	 */
	protected static function getStructureFields(): array {
		return self::AIMED_COLLECTIVE + [
			'amap/contract:/ferme/{id}/amap/{amap}/contrats' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/creer' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/creer/calendrier' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/bilan' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/periode' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglement' => 'id',
			'amap/contract:/ferme/{id}/amap/{amap}/contrats/{contract@int}/type' => 'id',
			'amap/index:/ferme/{id}/amap/{amap}' => 'id',
			'amap/index:/ferme/{id}/amap/{amap}/reglements' => 'id',
			'amap/index:/ferme/{id}/amap/{amap}/retrait' => 'id',
			'amap/index:cancelDelivery' => 'id',
			'amap/index:content' => 'id',
			'amap/index:createSales' => 'id',
			'amap/index:doCancelDelivery' => 'id',
			'amap/index:doContent' => 'id',
			'amap/index:doCreateSales' => 'id',
			'amap/index:doPostponeDelivery' => 'id',
			'amap/index:doUpdateContentQuantities' => 'id',
			'amap/index:heldDeck' => 'id',
			'amap/index:heldSales' => 'id',
			'amap/index:postponeDelivery' => 'id',
			'amap/sheet:/ferme/{id}/amap/{amap}/distributions/{distribution@int}/feuille' => 'id',
			'amap/sheet:/ferme/{id}/distributions/{distribution@int}/feuille' => 'id',
			'amap/sheet:credit' => 'id',
			'amap/sheet:doCollect' => 'id',
			'amap/sheet:doCollectCancel' => 'id',
			'amap/sheet:doCredit' => 'id',
			'amap/sheet:doPay' => 'id',
			'amap/sheet:pdf' => 'id',
			'amap/subscription:/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire' => 'id',
			'amap/subscription:/ferme/{id}/amap/{amap}/souscriptions/{subscription@int}' => 'id',
			'amap/subscriptionPayment:/ferme/{id}/amap/{amap}/reglements/echeances/{date}' => 'id',
		];
	}

	/** La configuration, que la page lit par l'AMAP de l'adresse : sur F2, B atteint la sienne. */
	protected static function getStructureFieldsOwnElement(): array {
		return [
			'amap/configuration:doDeleteCharterFile' => self::AMAP_CONFIGURATION,
			'amap/configuration:doResumeStart' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdate' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateCharter' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateDuties' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateDutyEmails' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateDutySettings' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateFeatures' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateFormCapacity' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateFormConfirmDays' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateFormEmail' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateFormField' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateFormWelcome' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateMembership' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdatePointDefault' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateRemind' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUpdateWindow' => self::AMAP_CONFIGURATION,
			'amap/configuration:doUploadCharterFile' => self::AMAP_CONFIGURATION,
			'amap/configuration:update' => self::AMAP_CONFIGURATION,
			'amap/configuration:updateWindow' => self::AMAP_CONFIGURATION,
			'amap/dashboard:doPostponeStart' => self::AMAP_CONFIGURATION,
		];
	}

	/**
	 * Les refus sans identifiant que lève la recherche d'un élément de F1 par la structure de B : le rattachement de
	 * l'AMAP postée parmi ceux de F2, ou celui posté parmi ceux de l'AMAP F2, et le contrat posté parmi les contrats
	 * publics de l'AMAP F2. La date de la feuille se refuse avec son identifiant (`validateProperty('amap')`), la
	 * souscription avec le sien (`canFollow`).
	 */
	protected static function getStructureBounds(): array {
		return [
			'amap\\Contract' => 'ContractLib::getPublicByAmapAndId() et SubscriptionLib::getSubscribableByAmap() ne trouvent pas le contrat posté parmi ceux de l\'AMAP de l\'adresse',
			'amap\\Producer' => 'ProducerLib::getMemorizedByProducer() ne trouve pas, parmi les rattachements de la structure de l\'adresse, celui de l\'AMAP postée, ni ProducerLib::getByAmapAndId() le rattachement posté parmi ceux de l\'AMAP de l\'adresse',
		];
	}

	/**
	 * Les routes d'une AMAP qui ouvrent sa structure par `id` ou par `amap` et désignent en plus un élément de A, que le
	 * banc n'attaque pas encore sur la structure de B (`getStructureFields()`), avec la tranche qui les visera.
	 */
	protected static function getStructureFieldsPending(): array {
		return [
			'amap/customerLink:doCreate' => 'à viser en L7g, les bornes derrière le rattachement : demande un attaquant administrateur d\'une ferme qui livre une AMAP dont il tient le bureau, la page écartant en silence les clients qu\'elle ne livre pas',
			'amap/customerLink:weigh' => 'à viser en L7g, les bornes derrière le rattachement : demande un attaquant administrateur d\'une ferme qui livre une AMAP dont il tient le bureau, la page écartant en silence les clients qu\'elle ne livre pas',
		];
	}

	/**
	 * Les routes `->get()` d'une AMAP, rejouées sur F1 passée AMAP (`testPosts()`). Celles de l'espace adhérent
	 * désignent l'AMAP par l'adresse (`id`) et lisent la fiche du compte connecté : B, qui n'en a pas, est renvoyé à
	 * l'entrée ou à l'accueil (`isRefusedResponse()`). Ce renvoi est la seule borne qu'il éprouve : un contrat et une
	 * souscription désignés en plus (`/contrats/{contract}/souscrire`, `/souscriptions/{subscription}`) ont la leur,
	 * la liste des contrats publics de l'AMAP et `canFollow`, que seul un attaquant adhérent de l'AMAP atteindrait.
	 */
	protected static function getGetRoutes(): array {
		return [
			'amap/customer:createMembershipCollection' => [\selling\Customer::class, 'ids'],
			'amap/customer:retireCollection' => [\selling\Customer::class, 'ids'],
			'amap/customerLink:create' => ['amapDelivered', 'structure'],
			'amap/distribution:createCollection' => ['amap', 'amap'],
			'amap/distribution:getCollectionCalendar' => ['amapSeason', 'amap'],
			'amap/distribution:updateDates' => ['amap', 'amap'],
			'amap/distribution:getUpdateCalendar' => ['amapSeason', 'amap'],
			'amap/distribution:updateSlotCollection' => [Distribution::class, 'ids'],
			'amap/distribution:cancelCollection' => [Distribution::class, 'ids'],
			'amap/home:/amap/{id@int}' => ['amapAdherent', 'id'],
			'amap/home:/amap/{id@int}/distribution' => ['amapAdherent', 'id'],
			'amap/home:/amap/{id@int}/contrats' => ['amapAdherent', 'id'],
			'amap/home:/amap/{id@int}/reglements' => ['amapAdherent', 'id'],
			'amap/home:/amap/{id@int}/adhesion' => ['amapAdherent', 'id'],
			'amap/home:/amap/{id@int}/decouvrir' => ['amapAdherent', 'id'],
			'amap/membershipRequest:acceptCollection' => [MembershipRequest::class, 'ids'],
			'amap/membershipRequest:refuseCollection' => [MembershipRequest::class, 'ids'],
			'amap/referent:createCollection' => ['amap', 'amap'],
			'amap/subscription:/amap/{id@int}/contrats/souscrire' => ['amapAdherent', 'id'],
			'amap/subscription:/amap/{id@int}/contrats/{contract@int}/souscrire' => ['amapAdherent', 'id'],
			'amap/subscription:/amap/{id@int}/souscriptions/{subscription@int}' => ['amapAdherent', 'id'],
			// Le titre d'une date de l'onglet ouvre la même route par `producer` et `dueAt` : une route n'a qu'une
			// entrée ici, et ce rattachement passe par `ProducerLib::readByElement()`, comme `doPay`, que le banc
			// rejoue ; le rattachement d'un autre producteur rend 404 (SubscriptionPaymentSwitch). La feuille de la
			// date de réception (`/@module/amap/SubscriptionPayment/quick` et `doQuick`) n'a pas d'entrée : c'est
			// un geste `quick` du module, que le banc rejoue de lui-même sur l'échéance du décor
			// (`attackModule()`), le témoin s'arrêtant au refus de redater une échéance à régler, après la borne.
			'amap/subscriptionPayment:payCollection' => [SubscriptionPayment::class, 'ids'],
			'amap/volunteer:/amap/{id@int}/permanences' => ['amapAdherent', 'id'],
		];
	}

	/**
	 * L'espace adhérent renvoie un compte qui n'a pas de fiche dans l'AMAP à l'entrée (`page/home.p.php`) ou à
	 * l'accueil, qui l'y renvoie à son tour (`page/subscription.p.php`, `page/volunteer.p.php`) : il n'y lit rien de
	 * l'AMAP.
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		if(($thrown instanceof \RedirectAction) === FALSE) {
			return FALSE;
		}

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);
		$url = new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($thrown);

		return in_array($url, [HomeUi::url($eStructure), HomeUi::urlEnter($eStructure)], TRUE);

	}

	/**
	 * Les cagnottes se créditent sur le rattachement de la structure à elle-même, côté producteur ; les autres routes se
	 * jouent sur la structure passée AMAP (`createAmapOf()`). Les routes de cagnotte passent d'abord : la structure reste AMAP
	 * jusqu'à la fin de la transaction. Les échéances se notent sur le même rattachement, et leurs routes suivent celles
	 * de cagnotte.
	 */
	protected static function getSecondElements(): array {
		return [
			// La fiche se cherche parmi celles que le rattachement règle par la cagnotte, et son absence rend 404
			'amap/wallet:doCredit' => ['customer' => ['commercialisation/amap/page/wallet.p.php', 'WalletLib::getForCredit($data->e, POST(\'customer\', \'?int\'))']],
			'amap/wallet:doCreditCollection' => ['customer' => ['commercialisation/amap/lib/Wallet.l.php', 'if(count($wallets) !== count($ids)) {', 1]],
			'amap/subscriptionPayment:doPay' => ['method' => 'SubscriptionPayment::method.check'],
			'amap/subscriptionPayment:doPayCollection' => ['method' => 'SubscriptionPayment::method.check'],
			'amap/customerLink:doCreate' => ['customers' => 'CustomerLink::customers.check'],
			'amap/configuration:doUpdatePointDefault' => ['pointDefault' => 'Configuration::pointDefault.owned'],
			'amap/subscription:doUpdateSecond' => ['customerSecond' => 'Subscription::customerSecond.owned'],
			'amap/volunteer:doCreate' => ['customer' => 'Volunteer::customer.registrable'],
			'amap/subscription:doCreate' => [
				'customer' => 'Subscription::customer.owned',
				'customerSecond' => 'Subscription::customerSecond.owned',
				'product' => 'Subscription::product.selectable',
				'shopPoint' => 'Subscription::shopPoint.served',
			],
			'amap/subscription:doUpdateProduct' => ['product' => 'Subscription::product.selectable'],
			'amap/duty:doCreate' => ['point' => 'Duty::point.available'],
			'amap/configuration:doUpdateDuties' => ['point' => 'Duty::point.available'],
			'amap/distribution:doUpdate' => ['point' => 'Distribution::point.check'],
			'amap/sheet:doPay' => ['method' => 'Payment::method.allowed'],
		];
	}

	protected function createSecondInput(string $key, string $field): array {

		// Un rattachement exige les informations légales de la structure qui livre (`Producer::legal`), que F2 n'a pas
		if($this->eStructure['siret'] === NULL) {

			// En direct : le formulaire jugerait un SIRET réel
			\structure\Structure::model()->update($this->eStructure, [
				'legalName' => 'Structure du banc',
				'legalCity' => 'Clermont-Ferrand',
				'siret' => '00000005000017',
			]);

			$this->eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		}

		return match($key) {
			'amap/wallet:doCredit' => [
				'id' => $this->createProducerWallet(),
				'customer' => $this->getCustomerWallet(),
				'amount' => '30.00',
				'description' => 'Chèque du banc',
				'paidAt' => date('Y-m-d', \Clock::shift('-1 day')),
			],
			'amap/wallet:doCreditCollection' => [
				'id' => $this->createProducerWallet(),
				'customer' => [$this->getCustomerWallet()],
				'amount' => ['30.00'],
				'description' => ['Chèque du banc'],
				'paidAt' => date('Y-m-d', \Clock::shift('-1 day')),
			],
			'amap/customerLink:doCreate' => $this->createCustomerLinkInput(),
			'amap/configuration:doUpdatePointDefault' => $this->createPointDefaultInput(),
			'amap/subscription:doUpdateSecond' => $this->createSecondAdherentInput(),
			'amap/volunteer:doCreate' => $this->createVolunteerInput(),
			'amap/subscriptionPayment:doPay' => [
				'id' => $this->createSubscriptionPaymentDue(),
				'method' => $this->getMethodOfProducer(),
				'origin' => '',
			],
			'amap/subscriptionPayment:doPayCollection' => [
				'ids' => [$this->createSubscriptionPaymentDue()],
				'method' => $this->getMethodOfProducer(),
			],
			'amap/subscription:doCreate' => $this->createSubscriptionInput(),
			'amap/subscription:doUpdateProduct' => $this->createUpdateProductInput(),
			'amap/duty:doCreate' => $this->createDutyInput(),
			'amap/configuration:doUpdateDuties' => $this->createDutiesInput(),
			'amap/distribution:doUpdate' => $this->createDistributionPointInput(),
			'amap/sheet:doPay' => $this->createSheetPayInput(),
		};

	}

	/**
	 * Les crédits de la cagnotte, les adhérents nés de la fiche, les configurations qui ont le point par défaut, les
	 * souscriptions que l'adhérent partage, ses inscriptions aux permanences, les règlements au moyen, les souscriptions
	 * qui portent la fiche, la formule ou le point, les postes et les listes du collectif au point, les dates qui le servent.
	 */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {

		return match($key) {
			'amap/wallet:doCredit', 'amap/wallet:doCreditCollection' => [\payment\Wallet::model()->whereCustomer($eElement)->count()],
			'amap/customerLink:doCreate' => [CustomerLink::model()->whereCustomerProducer($eElement)->count()],
			'amap/configuration:doUpdatePointDefault' => [Configuration::model()->wherePointDefault($eElement)->count()],
			'amap/subscription:doUpdateSecond' => [Subscription::model()->whereCustomerSecond($eElement)->count()],
			'amap/volunteer:doCreate' => [Volunteer::model()->whereCustomer($eElement)->count()],
			'amap/subscriptionPayment:doPay', 'amap/subscriptionPayment:doPayCollection', 'amap/sheet:doPay' => [\payment\Payment::model()->whereMethod($eElement)->count()],
			'amap/subscription:doCreate', 'amap/subscription:doUpdateProduct' => [match($field) {
				'customer' => Subscription::model()->whereCustomer($eElement)->count(),
				'customerSecond' => Subscription::model()->whereCustomerSecond($eElement)->count(),
				'product' => Subscription::model()->whereProduct($eElement)->count(),
				'shopPoint' => Subscription::model()->whereShopPoint($eElement)->count(),
			}],
			'amap/duty:doCreate' => [Duty::model()->wherePoint($eElement)->count()],
			'amap/configuration:doUpdateDuties' => [Configuration::model()->where('JSON_CONTAINS(duties, \'{"point": '.(int)$eElement['id'].'}\')')->count()],
			'amap/distribution:doUpdate' => [\shop\Date::model()->where('JSON_CONTAINS(points, \''.(int)$eElement['id'].'\')')->count()],
		};

	}

	/**
	 * La structure passée AMAP, livrée par une structure productrice que son administrateur administre aussi : F5 pour F1,
	 * comme `createAmapDelivered()`, et F4 pour F2, où B entre administrateur le temps de la transaction. F4 et F5 portent
	 * les informations légales qu'un rattachement exige (`ProducerLib::create()`). La fiche cochée est un client
	 * particulier de celle qui livre.
	 */
	private function createCustomerLinkInput(): array {

		$this->createAmapOf();

		$isAttacker = ($this->eStructure['id'] === \structure\FixtureLib::F2);
		$eStructureProducer = \structure\StructureLib::getById($isAttacker ? \structure\FixtureLib::F4 : \structure\FixtureLib::F5);

		$this->deliverAmap($eStructureProducer, $isAttacker ? $this->eUserAttacker : $this->eUserWitness);

		return [
			'structure' => $this->eStructure,
			'producer' => $eStructureProducer['id'],
			'customers' => [$this->createCustomerOfDelivering($eStructureProducer)],
		];

	}

	/** Un point de retrait neuf de la structure passée AMAP, que sa configuration n'a pas encore par défaut. */
	private function createPointDefaultInput(): array {

		$this->createAmapOf();

		return [
			'amap' => $this->eStructure,
			'pointDefault' => $this->createPoint(),
		];

	}

	/** Une souscription signée d'un contrat de la structure passée AMAP, et un autre adhérent qui la partage. */
	private function createSecondAdherentInput(): array {

		$this->createAmapOf();

		return [
			'id' => $this->createSubscription(new \user\User(), $this->createContractOfAmap(), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime()]),
			'customerSecond' => $this->createCustomer(),
			'secondPickup' => Subscription::ALTERNATE,
		];

	}

	/** Un poste de permanence de la structure passée AMAP, et un adhérent que le bureau y inscrit. */
	private function createVolunteerInput(): array {

		$this->createAmapOf();

		return [
			'duty' => $this->createDuty(),
			'customer' => $this->createCustomer(),
		];

	}

	/** Un moyen de la structure ouverte qu'une échéance accepte (`SubscriptionPaymentLib::getMethods()`). */
	private function getMethodOfProducer(): \payment\Method {
		return SubscriptionPaymentLib::getMethods($this->eStructure)->first();
	}

	/** Une formule du contrat ouvert de l'AMAP, au prix du produit. */
	private function createContractOfAmapWithProduct(): ContractProduct {

		$eContractProduct = new ContractProduct([
			'contract' => $this->createContractOfAmap(),
			'product' => $this->createProduct('Formule du banc '.uniqid()),
			'catalog' => new \catalog\Catalog(),
			'number' => 1.0,
		]);

		// Sans build() : il jugerait la quantité saisie, que le banc fixe à une valeur valide
		ContractProductLib::create($eContractProduct);

		return $eContractProduct;

	}

	/** Une échéance à noter : celle d'une souscription signée, réglée selon l'échéancier (`SubscriptionPayment::acceptPay()`). */
	private function createSubscriptionPaymentDue(): SubscriptionPayment {
		return $this->createSubscriptionPayment($this->createSubscription(new \user\User(), $this->createContract(), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime(), 'paymentMode' => Contract::SCHEDULE]));
	}

	/**
	 * Une inscription au contrat ouvert de l'AMAP : un adhérent à jour de son adhésion, que l'AMAP exige
	 * (`Subscription::customer.membership`), la date tenue qu'il retient, sans laquelle le minimum refuse
	 * (`dates.minimum`), un second adhérent, la formule et un point de retrait.
	 */
	private function createSubscriptionInput(): array {

		$this->createAmapOf();

		$eDistribution = $this->createDistributionHeldOfAmap();
		$eContractProduct = $this->createContractOfAmapWithProduct();

		return [
			'contract' => $eContractProduct['contract'],
			'customer' => $this->createMembership()['customer'],
			'kept' => [(string)$eDistribution['id']],
			'customerSecond' => $this->createCustomer(),
			'product' => $eContractProduct['product'],
			'number' => '1',
			'shopPoint' => $this->createPoint(),
			'origin' => 'collective',
		];

	}

	/** Un brouillon de souscription au contrat ouvert de l'AMAP, dont le producteur change la formule et les parts. */
	private function createUpdateProductInput(): array {

		$this->createAmapOf();

		$eContractProduct = $this->createContractOfAmapWithProduct();

		return [
			'id' => $this->createSubscription(new \user\User(), $eContractProduct['contract']),
			'product' => $eContractProduct['product'],
			'number' => '2',
			'side' => Subscription::PRODUCER,
			'notify' => '0',
		];

	}

	/** Une distribution de l'AMAP servie à un point neuf. */
	private function createDistributionAt(\shop\Point $ePoint): Distribution {

		$eDistribution = $this->createDistribution();

		// Sans build() : le lieu d'une date se choisit au panneau de la distribution, que le banc éprouve
		// (`DistributionLib::preparePoint()`), et la date ne sert ici que le point neuf
		\shop\DateLib::update(new \shop\Date(['id' => $eDistribution['shopDate']['id'], 'points' => [$ePoint['id']]]), ['points']);

		return DistributionLib::getById($eDistribution['id']);

	}

	/** Un poste ajouté à une date de l'AMAP, au point qu'elle sert, le seul où il peut se tenir (`DutyLib::preparePoints()`). */
	private function createDutyInput(): array {

		$this->createAmapOf();

		$ePoint = $this->createPoint();

		return [
			'distribution' => $this->createDistributionAt($ePoint),
			'name' => 'Poste du banc',
			'places' => '2',
			'point' => $ePoint,
		];

	}

	/**
	 * La liste des postes du collectif, une ligne à un point neuf de l'AMAP, sur l'empreinte de la liste que le formulaire
	 * montrait, sans laquelle `listChanged` refuse (`ConfigurationLib::updateDuties()`).
	 */
	private function createDutiesInput(): array {

		$this->createAmapOf();

		$ePoint = $this->createPoint();
		$cPoint = DutyLib::getPoints($this->eStructure);

		return [
			'amap' => $this->eStructure,
			'name' => ['Poste du banc'],
			'places' => ['2'],
			'point' => [$ePoint],
			'previous' => [''],
			'fingerprint' => DutyLib::getFingerprint(ConfigurationLib::readByStructure($this->eStructure), $cPoint),
		];

	}

	/** Une date de l'AMAP déplacée à un autre de ses points, le jour inchangé. */
	private function createDistributionPointInput(): array {

		$this->createAmapOf();

		$eDistribution = $this->createDistributionAt($this->createPoint());

		return [
			'id' => $eDistribution,
			'point' => $this->createPoint(),
			'deliveryDate' => $eDistribution['shopDate']['deliveryDate'],
		];

	}

	/**
	 * Le rang d'une souscription signée sur la feuille d'une date tenue, où la vente du jour attend son règlement
	 * (`cSalePayable`) : la souscription porte la formule et le prix qu'elle facture.
	 */
	private function createSheetPayInput(): array {

		$this->createAmapOf();

		$eProducer = $this->createProducerOfAmap();
		$ePoint = $this->createPoint();
		$eDistribution = $this->createDistributionAt($ePoint);

		// Sans build() : la date tenue naît du calendrier de la structure qui livre, jamais d'un formulaire
		DistributionHolderLib::create(new DistributionHolder([
			'distribution' => $eDistribution,
			'producer' => $eProducer,
			'status' => DistributionHolder::ACTIVE,
		]));

		$eContractProduct = $this->createContractOfAmapWithProduct();

		$eSubscription = $this->createSubscription(new \user\User(), $eContractProduct['contract'], [
			'status' => Subscription::SIGNED,
			'signedAt' => \Clock::datetime(),
			'product' => $eContractProduct['product'],
			'number' => 1.0,
			'unitPrice' => 10.0,
			'shopPoint' => $ePoint,
		]);

		// Sans build() : la ligne naît de la souscription (`SubscriptionDistributionLib::createBySubscription()`), jamais d'un formulaire
		SubscriptionDistributionLib::create(new SubscriptionDistribution([
			'subscription' => $eSubscription,
			'distribution' => $eDistribution,
		]));

		// Relu avec sa structure entière : la vente lit le pays et le code postal légaux de celle qui livre
		SaleLib::createByDistribution(ProducerLib::getById($eProducer['id']), $eDistribution);

		return [
			'id' => $this->eStructure,
			'origin' => 'producer',
			'producer' => $eProducer,
			'distribution' => $eDistribution,
			'subscription' => $eSubscription,
			'method' => $this->getMethodOfProducer(),
		];

	}

	/** La structure en mémoire passe AMAP, comme dans `becomeAmap()`, avec sa configuration et un point de retrait. */
	private function createAmapOf(): void {

		if($this->eStructure['type'] !== \structure\Structure::AMAP) {

			// En direct, comme dans becomeAmap()
			\structure\Structure::model()->update($this->eStructure, ['type' => \structure\Structure::AMAP]);

			$this->eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		}

		$this->openAmap();

	}

	/** L'échéance du jour, le client de F5 coché, et l'AMAP, ses rattachements, contrats et souscriptions, que les fabriques nomment. */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === 'today') {
			return \Clock::date();
		}

		if($value === 'monthLater') {
			return date('Y-m-d', \Clock::shift('+1 month'));
		}

		if($value === 'productOfStructure') {
			return $this->createProduct('Produit du banc '.uniqid())['id'];
		}

		if($value === 'contractsOfAmap') {
			$this->createMembershipOfWitness();
			$contracts = [$this->fabricate('contractOfAmap')['id'], $this->fabricate('contractOfAmap')['id']];
			// `doSubscribeSelection` lit les contrats dans les clés du champ (`array_keys(POST('contract', 'array'))`), la
			// sélection de l'adresse dans ses valeurs (`GET('selection', 'array')`)
			return array_combine($contracts, $contracts);
		}

		if($value === 'customerWallet') {
			return $this->getCustomerWallet()['id'];
		}

		if($value === 'customerOfDelivering') {
			return [$this->createCustomerOfDelivering()['id']];
		}

		if(in_array($value, ['amap', 'contractArchivedOfAmap', 'contractDraftOfAmap', 'contractOfAmap', 'contractOverOfAmap', 'contractRenewSourceOfAmap', 'distributionHeldOfAmap', 'distributionServedOfAmap', 'distributionWalletOfAmap', 'producerHeldOfAmap', 'producerOfAmap', 'producerPaymentOfAmap', 'subscriptionOfAdherent', 'subscriptionOfAmap', 'subscriptionSignedOfAdherent', 'subscriptionServedOfAmap'], TRUE)) {
			return ($name === 'selection') ? [$this->fabricate($value)['id']] : $this->fabricate($value)['id'];
		}

		return $this->getInputOfBench($name, $value);

	}

	protected function getTransactionModel(): \ModuleModel {
		return new \shop\DateModel();
	}

	/**
	 * Les PDF du paquet (bilan, feuille de distribution, pointage des échéances, engagement) s'impriment par le navigateur
	 * sans tête, sur une adresse de www.dev qui ne voit pas la transaction du test : le témoin passe les contrôles et
	 * reçoit la page blanche, sans lancer de rendu.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

		$this->eSubscriptionServed = new Subscription();
		$this->eCustomerWallet = new \selling\Customer();
		$this->eContractAttacker = new Contract();

		\main\PdfLib::setBlank(TRUE);

	}

	public function tearDown(): void {

		\main\PdfLib::setBlank(FALSE);

		parent::tearDown();

		// Les adhésions et les rattachements que `testSeconds()` pose partent avec la transaction, pas des mémoires du processus
		\structure\MemberLib::clearCache();
		$this->forgetProducers();

	}

	public function testInventory(): void {

		$this->assertInventory();

		$keys = array_column(array_filter($this->getAttackRoutes(), fn(array $route) => ($route['gesture'] !== NULL and in_array($route['module'], self::MODULES, TRUE))), 'key');

		$this->assertEquals([], array_values(array_diff(self::AMAP_ROUTES, $keys)), 'des routes de AMAP_ROUTES ne sont pas des routes d\'élément rejouées d\'un module de MODULES');
		$this->assertEquals([], array_values(array_intersect(self::AMAP_ROUTES, array_keys(self::EXCEPTIONS))), 'des routes de AMAP_ROUTES sont déclarées dans EXCEPTIONS, que le rejeu écarte');

	}

	public function testConfiguration(): void {
		$this->attackModule(Configuration::class);
	}

	public function testContract(): void {
		$this->attackModule(Contract::class);
	}

	public function testContractProduct(): void {
		$this->attackModule(ContractProduct::class);
	}

	public function testContractWaiting(): void {
		$this->attackModule(ContractWaiting::class);
	}

	public function testDistribution(): void {
		$this->attackModule(Distribution::class);
	}

	public function testDuty(): void {
		$this->attackModule(Duty::class);
	}

	public function testMembership(): void {
		$this->attackModule(Membership::class);
	}

	public function testMembershipRequest(): void {
		$this->attackModule(MembershipRequest::class);
	}

	public function testProducer(): void {
		$this->attackModule(Producer::class);
	}

	public function testReferent(): void {
		$this->attackModule(Referent::class);
	}

	public function testSubscription(): void {
		$this->attackModule(Subscription::class);
	}

	public function testSubscriptionDistribution(): void {
		$this->attackModule(SubscriptionDistribution::class);
	}

	public function testSubscriptionInvitation(): void {
		$this->attackModule(SubscriptionInvitation::class);
	}

	public function testSubscriptionPayment(): void {
		$this->attackModule(SubscriptionPayment::class);
	}

	public function testSubscriptionRequest(): void {
		$this->attackModule(SubscriptionRequest::class);
	}

	public function testVolunteer(): void {
		$this->attackModule(Volunteer::class);
	}

	public function testCustomer(): void {
		$this->attackModule(\selling\Customer::class);
	}

	public function testStructure(): void {
		$this->attackModule(\structure\Structure::class);
	}

	public function testWebsite(): void {
		$this->attackModule(\website\Website::class);
	}

	/**
	 * Les routes du module sur F1 ferme, puis celles de `AMAP_ROUTES` sur F1 passée AMAP, dans la même transaction. Reprend
	 * le filtre et l'assertion d'`attackModule()` du trait, à suivre s'ils changent. La sentinelle ne lit que l'appel
	 * (`AttackBenchSentinel::getPlayed()`) : les clés rejouées sur F1 AMAP se comparent à la liste.
	 */
	protected function attackModule(string $module): void {

		$routesAll = $this->getAttackRoutes();
		$routes = array_filter($routesAll, fn(array $route) => ($route['gesture'] !== NULL and $route['module'] === $module and ($route['create'] ?? FALSE) === FALSE));

		$this->assertTrue($routes !== [], $module.' n\'a plus de route d\'élément dans le paquet');

		$routesFarm = array_filter($routes, fn(array $route) => in_array($route['key'], self::AMAP_ROUTES, TRUE) === FALSE);
		$routesAmap = array_diff_key($routes, $routesFarm);

		$keysAmap = array_column(array_filter($routesAll, fn(array $route) => ($route['module'] === $module and in_array($route['key'], self::AMAP_ROUTES, TRUE))), 'key');
		$this->assertEquals($keysAmap, array_column($routesAmap, 'key'), $module.' : les routes de AMAP_ROUTES du module sont rejouées sur F1 passée AMAP');

		if($routesFarm !== []) {
			$this->attackRoutes($routesFarm);
		}

		if($routesAmap === []) {
			return;
		}

		// `attackRoutes()` s'arrête sans rien rendre sur une transaction perdue, et F1 passerait AMAP pour de bon
		if($this->assertTransaction($module.', avant de passer F1 AMAP') === FALSE) {
			return;
		}

		// La structure ferme en mémoire, rendue aux méthodes suivantes : le tearDown() n'annule que la base
		$eStructureFarm = $this->eStructure;

		$this->becomeAmap();

		try {
			$this->attackRoutes($routesAmap);
		} finally {
			$this->eStructure = $eStructureFarm;
		}

	}

	public function testPosts(): void {

		// La structure ferme en mémoire, rendue aux méthodes suivantes : le tearDown() n'annule que la base
		$eStructureFarm = $this->eStructure;

		$this->becomeAmap();

		try {
			$this->attackPosts();
		} finally {
			$this->eStructure = $eStructureFarm;
			// L'adhésion du témoin à F5 (`createAmapDelivered()`) part avec la transaction, pas des adhésions lues une fois
			// par processus
			\structure\MemberLib::clearCache();
		}

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Configuration::class => $this->createConfiguration(),
			Contract::class => $this->createContract(),
			ContractProduct::class => $this->createContractProduct(),
			ContractWaiting::class => $this->createContractWaiting(),
			Distribution::class => $this->createDistribution(),
			Duty::class => $this->createDuty(),
			Membership::class => $this->createMembership(),
			MembershipRequest::class => $this->createMembershipRequest(),
			Producer::class => $this->createProducerOfAmap(),
			Referent::class => $this->createReferent(),
			Subscription::class => $this->createSubscription(),
			SubscriptionDistribution::class => $this->createSubscriptionDistribution(),
			SubscriptionInvitation::class => $this->createSubscriptionInvitation(),
			SubscriptionPayment::class => $this->createSubscriptionPayment(),
			SubscriptionRequest::class => $this->createSubscriptionRequest(),
			Volunteer::class => $this->createVolunteer(),
			\selling\Customer::class => $this->createCustomer(),
			\website\Website::class => $this->createWebsite(),
			'contractHeld' => $this->createContractHeld(),
			'contractWaitingOwn' => $this->createContractWaiting($this->eUserWitness),
			'contractWaitingOffered' => $this->createContractWaitingOffered(),
			'customerInvitable' => $this->createCustomerInvitable(),
			'customerRetired' => $this->createCustomerRetired(),
			'distributionCanceled' => $this->createDistributionCanceled(),
			'subscriptionInvitationOwn' => $this->createSubscriptionInvitation($this->eUserWitness),
			'subscriptionRequestOwn' => $this->createSubscriptionRequest($this->eUserWitness),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			'amap' => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			'amapSeason' => $this->createAmapSeason(),
			'amapDelivered' => $this->createAmapDelivered(),
			'amapAdherent' => $this->createAmapAdherent(),
			'amapAdherentEmail' => $this->createAmapAdherentEmail(),
			'contractDraftOfAmap' => $this->createContract($this->createProducerOfAmap()),
			'contractOfAmap' => $this->createContractOfAmap(),
			'contractOverOfAmap' => $this->createContractOverOfAmap(),
			'contractOfAdherent' => $this->createContractOfAdherent(),
			'contractArchivedOfAmap' => $this->createContractArchivedOfAmap(),
			'contractRenewSourceOfAmap' => $this->createContractRenewSourceOfAmap(),
			'contractWaitingListedOfAmap' => $this->createContractWaiting(eContract: $this->createContractOfAmap(values: ['places' => 10])),
			'distributionHeldOfAmap' => $this->createDistributionHeldOfAmap(),
			'distributionServedOfAmap' => $this->createDistributionServedOfAmap(Contract::SALE),
			'distributionWalletOfAmap' => $this->createDistributionServedOfAmap(Contract::WALLET),
			'producerArchivedOfAmap' => $this->createProducerArchivedOfAmap(),
			'producerDated' => $this->createProducerDated(),
			'producerWallet' => $this->createProducerWallet(),
			'producerHeldOfAmap' => $this->createProducerHeldOfAmap(),
			'producerManageGrantedOfAmap' => $this->createProducerManageOfAmap(Producer::GRANTED),
			'producerManageNoneOfAmap' => $this->createProducerManageOfAmap(Producer::NONE),
			'producerManageRequestedOfAmap' => $this->createProducerManageOfAmap(Producer::REQUESTED),
			'producerOfAmap' => $this->createProducerOfAmap(),
			'producerPaymentOfAmap' => $this->createProducerPaymentOfAmap(),
			'referentOfAmap' => $this->createReferentOfAmap(),
			'subscriptionOfAdherent' => $this->createSubscriptionOfAdherent(),
			'subscriptionOfAmap' => $this->createSubscription(new \user\User(), $this->createContractOfAmap()),
			'subscriptionOrderOfAmap' => $this->createSubscription(new \user\User(), $this->createContractOfAmap(Contract::ORDER_BY_DATE), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime()]),
			'subscriptionShareLeftOfAmap' => $this->createSubscription($this->eUserWitness, $this->createContractOfAmap(), ['secondLeftName' => 'Second du banc']),
			'subscriptionSharedOfAmap' => $this->createSubscription(new \user\User(), $this->createContractOfAmap(), ['customerSecond' => $this->createCustomer($this->eUserWitness)]),
			'subscriptionSignedOfAmap' => $this->createSubscription(new \user\User(), $this->createContractOfAmap(), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime()]),
			'subscriptionSignedOfAdherent' => $this->createSubscription($this->eUserWitness, $this->createContractOfAmap(), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime()]),
			'subscriptionServedOfAmap' => $this->getSubscriptionServed(),
			'subscriptionSignableOfAmap' => $this->createSubscriptionSignableOfAmap(),
			'subscriptionRequestServed' => $this->createSubscriptionRequestServed($this->createSubscriptionRequest()),
			'subscriptionRequestServedOfAmap' => $this->createSubscriptionRequestServed($this->createSubscriptionRequest(eContract: $this->createContractOfAmap(), values: ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime()])),
		};

	}

	/** Une configuration par structure (`UNIQUE amap`) : chaque route de la méthode reprend celle de F1. */
	private function createConfiguration(): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($this->eStructure);

		if($eConfiguration->notEmpty()) {
			return $eConfiguration;
		}

		// La configuration qu'une AMAP reçoit à sa création, posée sur F1, une ferme qui n'en a pas
		ConfigurationLib::createForStructure($this->eStructure);

		return ConfigurationLib::readByStructure($this->eStructure);

	}

	/**
	 * F1 devient une AMAP, le temps de la transaction de la méthode, avec la configuration et la boutique qu'une AMAP
	 * reçoit à sa création, toutes ses fonctionnalités allumées (le formulaire d'adhésion et les permanences ouvrent
	 * leurs pages), et un point de retrait.
	 */
	private function becomeAmap(): void {

		// En direct : une structure naît AMAP et ne le devient pas, et le banc n'a besoin que de l'état, que le
		// tearDown() annule avec la transaction
		\structure\Structure::model()->update(\structure\StructureLib::getById(\structure\FixtureLib::F1), ['type' => \structure\Structure::AMAP]);

		// Relue : la configuration et la boutique d'une AMAP se créent sur la structure en mémoire
		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$this->openAmap();

	}

	/** La configuration de l'AMAP en mémoire, toutes fonctionnalités allumées, et un point de retrait. */
	private function openAmap(): void {

		$eConfiguration = $this->createConfiguration();
		$eConfiguration['features'] = Configuration::FEATURES;

		ConfigurationLib::update($eConfiguration, ['features']);

		// Le point de retrait où l'adhérent prend ses paniers, sans lequel aucun contrat ne se souscrit
		// (`SubscriptionLib::isSubscribable()`)
		$this->createPoint();

	}

	/**
	 * Joue l'attaque (b) visée d'une route de `AIMED_COLLECTIVE` sur F2 passée AMAP, avec sa configuration et un point
	 * de retrait comme F1 (`openAmap()`), et une fiche d'adhérent de B. La sélection de contrats y porte en plus un
	 * contrat ouvert de l'AMAP de B, le seul que la page doit retenir. F2 redevient ensuite ce que le décor pose : ce
	 * que le rejeu y a créé reste dans la transaction, que le tearDown() annule.
	 */
	protected function replayAimed(string $key, array $input, array $address, \Closure $replay): array {

		if(array_key_exists($key, self::AIMED_COLLECTIVE) === FALSE) {
			return $replay($input, $address);
		}

		$eStructure = $this->eStructure;
		$eStructureAttacker = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$type = $eStructureAttacker['type'];

		// En direct, comme F1 dans becomeAmap()
		\structure\Structure::model()->update($eStructureAttacker, ['type' => \structure\Structure::AMAP]);

		try {

			$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F2);

			$this->openAmap();
			$this->createCustomer($this->eUserAttacker);

			if($key === self::AIMED_SELECTION) {

				$this->eContractAttacker = $this->createContractOfAttacker();

				if(array_key_exists('selection', $address)) {
					$address['selection'][] = $this->eContractAttacker['id'];
				} else {
					$input['selection'][] = $this->eContractAttacker['id'];
				}

			}

			// Le rattachement de B que `createContractOfAttacker()` vient de poser n'est pas dans la mémoire des AMAP que
			// F1 livre, lue avant lui : la page la relirait sans lui
			$this->forgetProducers();

			return $replay($input, $address);

		} finally {

			$this->eStructure = $eStructure;

			\structure\Structure::model()->update($eStructureAttacker, ['type' => $type]);

			$this->forgetProducers();

		}

	}

	/**
	 * Un contrat ouvert de l'AMAP de B, que F1 livre : F2, dont le décor ne pose pas l'identité légale, ne se rattache
	 * pas à elle-même (`Producer::legal`).
	 */
	private function createContractOfAttacker(): Contract {

		$eProducer = new Producer([
			'amap' => $this->eStructure,
			'producer' => \structure\StructureLib::getById(\structure\FixtureLib::F1),
			'user' => $this->eUserAttacker,
		]);

		$fw = new \FailWatch();

		// Sans build() : il jugerait la structure choisie au formulaire d'invitation, que le banc fixe à F1
		ProducerLib::create($eProducer);

		$this->assertTrue($fw->ok(), 'le rattachement de F1 à l\'AMAP de B est créé : '.json_encode($fw->get()));

		return $this->openContract($this->createContract($eProducer));

	}

	/**
	 * La sélection de contrats écarte en silence un contrat que l'AMAP de l'adresse n'ouvre pas : B est renvoyé au
	 * formulaire du seul contrat de son AMAP qui reste. Un refus de sa fiche le renverrait à l'accueil, et le contrat
	 * de A gardé lui ouvrirait le formulaire de la sélection.
	 */
	protected function isRefusedAimedResponse(string $key, \Throwable $thrown): bool {

		if($key !== self::AIMED_SELECTION or ($thrown instanceof \RedirectAction) === FALSE) {
			return FALSE;
		}

		$url = new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($thrown);

		return ($url === SubscriptionUi::urlSubscribe(\structure\StructureLib::getById(\structure\FixtureLib::F2), $this->eContractAttacker));

	}

	/**
	 * L'AMAP dont le jour de distribution est posé, à côté du point de retrait de `becomeAmap()` : la pose et la
	 * modification des dates ne s'ouvrent qu'à une AMAP à qui rien ne manque (`DistributionLib::getCollectionMissing()`).
	 */
	private function createAmapSeason(): \structure\Structure {

		$eConfiguration = $this->createConfiguration();
		$eConfiguration['day'] = Configuration::SATURDAY;

		ConfigurationLib::update($eConfiguration, ['day']);

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	/** L'AMAP, où le témoin a une fiche d'adhérent active. */
	private function createAmapAdherent(): \structure\Structure {

		$this->createCustomer($this->eUserWitness);

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	/**
	 * L'AMAP, où la fiche du témoin a une adresse : les messages du bureau se règlent sur le contact de cette adresse,
	 * et une fiche sans adresse n'en a pas (`home:doUpdateOptIn`).
	 */
	private function createAmapAdherentEmail(): \structure\Structure {

		$eCustomer = $this->createCustomer($this->eUserWitness);

		if($eCustomer['email'] === NULL) {

			// Une adresse du domaine réservé, où rien n'est délivré. Sans build() : le banc fixe une adresse valide
			$eCustomer['oldEmail'] = NULL;
			$eCustomer['email'] = 'banc.'.uniqid().'@example.org';

			\selling\CustomerLib::update($eCustomer, ['email']);

		}

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	/**
	 * L'adhésion à jour du témoin dans l'AMAP. Sans elle, le formulaire de plusieurs contrats le renvoie à
	 * l'accueil (`page/subscription.p.php`), l'adresse même où un refus renvoie B (`isRefusedResponse()`).
	 * Sans `build()` ni cotisation : le banc veut l'état d'une adhésion valide, pas le formulaire du bureau.
	 */
	private function createMembershipOfWitness(): void {

		$eStructureAmap = $this->createAmapAdherent();
		$eCustomer = $this->createCustomer($this->eUserWitness);

		if(Membership::model()->whereCustomer($eCustomer)->whereStatus(Membership::VALID)->exists()) {
			return;
		}

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = \Clock::date();
		$eMembership['endAt'] = date('Y-m-d', \Clock::shift('+1 year'));

		MembershipLib::create($eMembership);

	}

	/** Un rattachement de F1 à l'AMAP qu'elle est devenue, un seul par couple (`UNIQUE amap, producer`) : chaque route de la méthode reprend le même. */
	private function createProducerOfAmap(): Producer {

		$eProducer = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($this->eStructure)
			->whereProducer($this->eStructure)
			->get();

		if($eProducer->notEmpty()) {
			return $eProducer;
		}

		$eProducer = new Producer([
			'amap' => $this->eStructure,
			'producer' => $this->eStructure,
			'user' => $this->eUserWitness,
		]);

		$fw = new \FailWatch();

		// Sans build() : il jugerait la structure choisie au formulaire d'invitation, que le banc fixe à F1
		ProducerLib::create($eProducer);

		$this->assertTrue($fw->ok(), 'le rattachement de F1 à l\'AMAP est créé : '.json_encode($fw->get()));

		$this->forgetProducers();

		return $eProducer;

	}

	/**
	 * Les AMAP que livre une structure sont lues une fois par processus (`ProducerLib::getMemorizedByProducer()`), et
	 * les pages du producteur y cherchent le rattachement que l'adresse nomme : sans remise à zéro, elles liraient
	 * celles d'une méthode passée, dont la transaction est annulée, et non le rattachement neuf de F1.
	 */
	private function forgetProducers(): void {
		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);
	}

	/**
	 * Une date à venir de l'AMAP, que son rattachement tient, sous une formule d'un contrat ouvert de panier de saison
	 * qui la couvre : les gestes du producteur sur une date (fiche, ventes, contenu, annulation, report, feuille) ne
	 * lisent que les dates qu'il tient (`DistributionHolderLib::getUpcomingByProducer()`), et le contenu que celles
	 * qu'une formule de saison couvre (`DistributionContentLib::fillByProducer()`).
	 */
	private function createDistributionHeldOfAmap(): Distribution {

		$eProducer = $this->createProducerOfAmap();

		// La première date tenue est la seule où se créent les ventes (`DistributionHolderLib::getSalesOpen()`) : la
		// méthode reprend celle qu'une route précédente a fabriquée, tant qu'aucun geste ne l'a annulée ni reportée.
		$eDistribution = DistributionHolderLib::getUpcomingByProducer($eProducer)->first();

		if($eDistribution !== NULL) {
			return $eDistribution;
		}

		$eDistribution = $this->createDistribution();

		// Sans build() : la date tenue naît du calendrier de la structure qui livre, jamais d'un formulaire
		DistributionHolderLib::create(new DistributionHolder([
			'distribution' => $eDistribution,
			'producer' => $eProducer,
			'status' => DistributionHolder::ACTIVE,
		]));

		// Sans build() : il jugerait la quantité saisie, que le banc fixe à une valeur valide
		ContractProductLib::create(new ContractProduct([
			'contract' => $this->createContractOfAmap(),
			'product' => $this->createProduct('Formule du banc '.uniqid()),
			'catalog' => new \catalog\Catalog(),
			'number' => 1.0,
		]));

		return $eDistribution;

	}

	/** Le rattachement de l'AMAP, qui tient une date à venir : le tunnel d'ouverture d'un contrat ne s'ouvre que sur elles. */
	private function createProducerHeldOfAmap(): Producer {

		$this->createDistributionHeldOfAmap();

		return $this->createProducerOfAmap();

	}

	/**
	 * Une date tenue où une souscription signée du rattachement a son panier : la feuille de distribution ne rend un
	 * rang, que ses gestes relisent (`SheetLib::getRow()`), qu'à une souscription servie ce jour-là. La souscription
	 * se garde pour le champ `subscription` du même rejeu (`getSubscriptionServed()`), que `INPUTS` pose après la date.
	 * Son moyen de règlement ouvre le geste : « Réglé » ne pointe que les ventes d'une souscription réglée à la
	 * distribution, « Créditer » que la cagnotte d'une souscription réglée par elle (`WalletLib::getForCredit()`).
	 */
	private function createDistributionServedOfAmap(string $paymentMode): Distribution {

		$eDistribution = $this->createDistributionHeldOfAmap();

		$this->eSubscriptionServed = $this->createSubscription(new \user\User(), $this->createContractOfAmap(), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime(), 'paymentMode' => $paymentMode]);

		// Sans build() : la ligne naît de la souscription (`SubscriptionDistributionLib::createBySubscription()`), jamais d'un formulaire
		SubscriptionDistributionLib::create(new SubscriptionDistribution([
			'subscription' => $this->eSubscriptionServed,
			'distribution' => $eDistribution,
		]));

		return $eDistribution;

	}

	private function getSubscriptionServed(): Subscription {

		$this->assertTrue($this->eSubscriptionServed->notEmpty(), 'la souscription servie est fabriquée avec sa date, posée avant elle dans INPUTS');

		// Lue une fois par route : une route suivante qui ne fabrique pas sa date ne reprend pas celle-ci
		$eSubscription = $this->eSubscriptionServed;
		$this->eSubscriptionServed = new Subscription();

		return $eSubscription;

	}

	/**
	 * Un contrat archivé du rattachement de l'AMAP, qui livre une date tenue de sa période : seul un tel contrat a un
	 * bilan (`BalanceLib::fillBalanceByContracts()`).
	 */
	private function createContractArchivedOfAmap(): Contract {

		$this->createDistributionHeldOfAmap();

		$eContract = $this->createContractOfAmap();

		ContractLib::archive($eContract);

		return $eContract;

	}

	/**
	 * Un contrat ouvert du rattachement de l'AMAP, commencé avant le contrat du geste et qui porte une souscription
	 * signée : seul un tel contrat se reconduit (`ContractLib::getRenewSources()`).
	 */
	private function createContractRenewSourceOfAmap(): Contract {

		$eContract = $this->createContractOfAmap(values: [
			'startAt' => date('Y-m-d', \Clock::shift('-30 days')),
			'endAt' => date('Y-m-d', \Clock::shift('+5 days')),
		]);

		$this->createSubscription(new \user\User(), $eContract, ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime()]);

		return $eContract;

	}

	/**
	 * Un brouillon de souscription au contrat ouvert de l'AMAP, qui retient une date tenue à venir : seul un brouillon
	 * qui engage au moins une date se signe (`Subscription::acceptSign()`).
	 */
	private function createSubscriptionSignableOfAmap(): Subscription {

		$eDistribution = $this->createDistributionHeldOfAmap();

		$eSubscription = $this->createSubscription(new \user\User(), $this->createContractOfAmap());

		// Sans build() : la ligne naît de la souscription (`SubscriptionDistributionLib::createBySubscription()`), jamais d'un formulaire
		SubscriptionDistributionLib::create(new SubscriptionDistribution([
			'subscription' => $eSubscription,
			'distribution' => $eDistribution,
		]));

		return $eSubscription;

	}

	/**
	 * Le rattachement de F1 à l'AMAP, retiré par l'écriture du produit (`ProducerLib::archive()`) : seul
	 * `acceptRestore()` le laisse réactiver, et la réactivation du témoin le rend actif aux routes suivantes.
	 */
	private function createProducerArchivedOfAmap(): Producer {

		$eProducer = $this->createProducerOfAmap();

		if($eProducer['status'] === Producer::ACTIVE) {
			ProducerLib::archive($eProducer);
		}

		$this->assertEquals(Producer::ARCHIVED, Producer::model()->whereId($eProducer['id'])->getValue('status'), 'le rattachement de F1 à l\'AMAP est retiré');

		return $eProducer;

	}

	/**
	 * Le rattachement de F1 à l'AMAP dans l'état de la gestion des contrats que le geste du bureau attend : sans
	 * demande, demandée la veille, ou accordée. Chaque geste change cet état sur le rattachement que les routes de la
	 * méthode partagent : il se repose à chaque fabrique.
	 */
	private function createProducerManageOfAmap(string $manage): Producer {

		$eProducer = $this->createProducerOfAmap();
		$eProducer['manage'] = $manage;
		$eProducer['manageRequestedAt'] = ($manage === Producer::NONE) ? NULL : date('Y-m-d H:i:s', \Clock::shift('-1 day'));
		$eProducer['manageAnsweredAt'] = NULL;

		// En direct : l'accord ne s'écrit que du côté de la structure qui livre (`Producer::properties()`, étape `answer`),
		// une demande attend le délai qui suit la précédente, et le banc ne pose que l'état
		Producer::model()->update($eProducer, $eProducer->extracts(['manage', 'manageRequestedAt', 'manageAnsweredAt']));

		return $eProducer;

	}

	/**
	 * Le rattachement de l'AMAP, avec une échéance du jour sur une souscription signée réglée par échéancier, seul mode
	 * où le pointage imprime une échéance à régler (`SubscriptionPaymentLib::isOnDatePage()`).
	 */
	private function createProducerPaymentOfAmap(): Producer {

		$this->createSubscriptionPayment($this->createSubscription(new \user\User(), $this->createContractOfAmap(), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime(), 'paymentMode' => Contract::SCHEDULE]));

		return $this->createProducerOfAmap();

	}

	/**
	 * Le rattachement de F1 avec une distribution à venir de son AMAP : le panneau des dates ne s'ouvre que sur une date
	 * à choisir (`Producer::acceptUpdateDates()`), celles de `DistributionLib::getUpcomingByAmap()`.
	 */
	private function createProducerDated(): Producer {

		$eProducer = $this->createProducerOfAmap();

		$this->createDistribution();

		return $eProducer;

	}

	/**
	 * Le rattachement de F1, avec une souscription signée réglée par la cagnotte à un contrat ouvert : la
	 * cagnotte et l'historique d'un adhérent ne se lisent que parmi les souscriptions du rattachement
	 * (`WalletLib::getForCredit()`, `PaymentHistoryLib::getCustomer()`). La fiche se garde pour le champ `customer` du
	 * même rejeu (`getCustomerWallet()`).
	 */
	private function createProducerWallet(): Producer {

		$eProducer = $this->createProducerOfAmap();

		$eSubscription = $this->createSubscription(new \user\User(), $this->openContract($this->createContract($eProducer)), ['status' => Subscription::SIGNED, 'signedAt' => \Clock::datetime(), 'paymentMode' => Contract::WALLET]);

		$this->eCustomerWallet = $eSubscription['customerProducer'];

		return $eProducer;

	}

	private function getCustomerWallet(): \selling\Customer {

		$this->assertTrue($this->eCustomerWallet->notEmpty(), 'la fiche réglée par la cagnotte est fabriquée avec son rattachement, l\'élément de la route');

		// Lue une fois par route : une route suivante qui ne fabrique pas son rattachement ne reprend pas celle-ci
		$eCustomer = $this->eCustomerWallet;
		$this->eCustomerWallet = new \selling\Customer();

		return $eCustomer;

	}

	/** Un client particulier de la structure qui livre, F5 par défaut, que « Ajouter depuis mes clients » propose comme adhérent. */
	private function createCustomerOfDelivering(\structure\Structure $eStructureProducer = new \structure\Structure()): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructureProducer->empty() ? \structure\StructureLib::getById(\structure\FixtureLib::F5) : $eStructureProducer,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'user' => new \user\User(),
			'firstName' => 'Client',
			'lastName' => 'du banc '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : il jugerait les noms et les pays saisis, que le banc fixe à des valeurs valides
		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	/** Le témoin référent du rattachement de l'AMAP, un par personne (`UNIQUE producer, user`) : chaque route le reprend, ou le recrée après un retrait. */
	private function createReferentOfAmap(): Referent {

		$eProducer = $this->createProducerOfAmap();

		$eReferent = Referent::model()
			->select(Referent::getSelection())
			->whereProducer($eProducer)
			->whereUser($this->eUserWitness)
			->get();

		if($eReferent->notEmpty()) {
			return $eReferent;
		}

		$eReferent = new Referent([
			'producer' => $eProducer,
			'user' => $this->eUserWitness,
		]);

		// Sans build() : le référent se choisit parmi les membres, que le banc fixe à l'administrateur de F1
		ReferentLib::create($eReferent);

		return $eReferent;

	}

	/**
	 * L'AMAP, livrée par F5, que son bureau administre aussi : « Ajouter depuis mes clients » n'ouvre qu'une structure
	 * productrice que le compte administre et qui livre l'AMAP (`CustomerLinkLib::getStructures()`), et F1, devenue
	 * l'AMAP, n'en est plus une. F5 porte les informations légales qu'un rattachement exige (`ProducerLib::create()`),
	 * que F2 n'a pas, et le témoin y entre administrateur le temps de la transaction. B, qui n'est ni à F5 ni à
	 * l'AMAP, y reste étranger.
	 */
	private function createAmapDelivered(): \structure\Structure {

		$this->deliverAmap(\structure\StructureLib::getById(\structure\FixtureLib::F5), $this->eUserWitness);

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	/** La structure en mémoire livrée par `$eStructureProducer`, que `$eUser` administre le temps de la transaction. */
	private function deliverAmap(\structure\Structure $eStructureProducer, \user\User $eUser): void {

		$fw = new \FailWatch();

		if(\structure\MemberLib::getByUserAndStructure($eUser, $eStructureProducer)->empty()) {

			// Hors build(), comme le pose InviteLib::accept()
			\structure\MemberLib::create(new \structure\Member([
				'user' => $eUser,
				'structure' => $eStructureProducer,
				'role' => \structure\RoleLib::getOne($eStructureProducer, 'admin'),
				'status' => \structure\Member::IN,
			]));

			// Les adhésions du compte, lues une fois par processus, se relisent avec la structure qui livre
			\structure\MemberLib::clearCache();

		}

		if(Producer::model()->whereAmap($this->eStructure)->whereProducer($eStructureProducer)->exists() === FALSE) {

			// Sans build() : il jugerait la structure choisie au formulaire d'invitation, que le banc fixe
			ProducerLib::create(new Producer([
				'amap' => $this->eStructure,
				'producer' => $eStructureProducer,
				'user' => $eUser,
			]));

			$this->forgetProducers();

		}

		$this->assertTrue($fw->ok(), $eUser['email'].' administre '.$eStructureProducer['name'].', rattachée à l\'AMAP : '.json_encode($fw->get()));

	}

	/** Le site de F1, dans la base de F1, un par structure (`UNIQUE structure`) : chaque route de la méthode reprend le même. */
	private function createWebsite(): \website\Website {

		$eWebsite = \website\WebsiteLib::getByStructure($this->eStructure);

		if($eWebsite->notEmpty()) {
			return $eWebsite;
		}

		$eWebsite = new \website\Website([
			'structure' => $this->eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $this->eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => 'zzbanc'.uniqid()]);
		$eWebsite->build(\website\WebsiteLib::getPropertiesCreate(), [
			'name' => 'Site du banc'
		]);

		\website\WebsiteLib::create($eWebsite);

		$this->assertTrue($fw->ok(), 'le site de F1 est créé : '.json_encode($fw->get()));

		return $eWebsite;

	}

	/** Un contrat publié du rattachement de l'AMAP, que l'adhérent souscrit. `$values` : comme `createContract()`. */
	private function createContractOfAmap(string $profile = Contract::SEASON_BASKET, array $values = []): Contract {

		return $this->openContract($this->createContract($this->createProducerOfAmap(), $profile, $values));

	}

	/**
	 * Un contrat publié de l'AMAP, terminé : la liste des souscriptibles l'écarte, et le formulaire de souscription ne
	 * le trouve plus que par la liste publique (`ContractLib::getPublicByAmapAndId()`), qui en rend la raison au lieu
	 * d'une 404. C'est cette lecture-là que l'attaque (b) éprouve : un contrat ouvert y tiendrait aussi par la liste
	 * des souscriptibles, et une lecture par l'identifiant seul passerait le banc au vert.
	 */
	private function createContractOverOfAmap(): Contract {

		return $this->createContractOfAmap(values: [
			'startAt' => date('Y-m-d', \Clock::shift('-90 days')),
			'endAt' => date('Y-m-d', \Clock::shift('-7 days')),
		]);

	}

	/** Le contrat publié. */
	private function openContract(Contract $eContract): Contract {

		$eContract['status'] = Contract::OPEN;

		// Par le Lib sans `publish()` : il exige des produits et des dates, et le banc ne pose que l'état publié
		ContractLib::update($eContract, ['status']);

		return $eContract;

	}

	/** Un contrat publié de l'AMAP, où le témoin a une fiche d'adhérent active. */
	private function createContractOfAdherent(): Contract {

		$this->createAmapAdherent();

		return $this->createContractOfAmap();

	}

	/** La souscription du témoin, adhérent de l'AMAP, à un contrat publié. */
	private function createSubscriptionOfAdherent(): Subscription {
		return $this->createSubscription($this->eUserWitness, $this->createContractOfAmap());
	}

	/** `$values` : une période autre que celle du banc, ou des places, posées à l'insertion. */
	private function createContract(Producer $eProducer = new Producer(), string $profile = Contract::SEASON_BASKET, array $values = []): Contract {

		$eContract = new Contract($values + [
			'producer' => $eProducer->empty() ? $this->createProducerOfAmap() : $eProducer,
			'name' => 'Contrat du banc '.uniqid(),
			'profile' => $profile,
			'status' => Contract::DRAFT,
			'source' => Contract::PRODUCER,
			'startAt' => date('Y-m-d', \Clock::shift('+7 days')),
			'endAt' => date('Y-m-d', \Clock::shift('+90 days')),
			'orderDelay' => 2,
		]);

		// Sans build() : il jugerait la période et le profil saisis, que le banc fixe à des valeurs valides
		ContractLib::create($eContract);

		return $eContract;

	}

	/**
	 * Un brouillon dont le rattachement tient une date à venir : `Contract::acceptUpdatePeriod()` ne règle la période
	 * que sur des dates tenues (`DistributionHolderLib::countUpcomingByProducer()`).
	 */
	private function createContractHeld(): Contract {

		$eContract = $this->createContract();

		$eDistributionHolder = new DistributionHolder([
			'distribution' => $this->createDistribution(),
			'producer' => $eContract['producer'],
			'status' => DistributionHolder::ACTIVE,
		]);

		// Sans build() : la date tenue naît du calendrier de la structure qui livre, jamais d'un formulaire
		DistributionHolderLib::create($eDistributionHolder);

		return $eContract;

	}

	private function createContractProduct(): ContractProduct {

		$eContractProduct = new ContractProduct([
			'contract' => $this->createContract(),
			'product' => $this->createProduct('Formule du banc '.uniqid()),
			'catalog' => new \catalog\Catalog(),
			'number' => 1.0,
		]);

		// Sans build() : il jugerait la quantité saisie, que le banc fixe à une valeur valide
		ContractProductLib::create($eContractProduct);

		return $eContractProduct;

	}

	/**
	 * `$eUser` : le compte de l'adhérent, qui seul se retire ou décline (`Customer::canPublic()`). `$eContract` : un
	 * contrat ouvert avec des places, où seule une place se propose (`ContractWaiting::acceptOffer()`).
	 */
	private function createContractWaiting(\user\User $eUser = new \user\User(), Contract $eContract = new Contract()): ContractWaiting {

		$eContractWaiting = new ContractWaiting([
			'contract' => $eContract->empty() ? $this->createContract() : $eContract,
			'customer' => $this->createCustomer($eUser),
			'membershipRequest' => new MembershipRequest(),
		]);

		// Sans build() : une inscription sur la liste d'attente naît d'une demande d'adhésion, jamais d'un formulaire du bureau
		ContractWaitingLib::create($eContractWaiting);

		return $eContractWaiting;

	}

	/** La place proposée au témoin et encore ouverte, que seul `acceptDecline()` laisse refuser. */
	private function createContractWaitingOffered(): ContractWaiting {

		$eContractWaiting = $this->createContractWaiting($this->eUserWitness);

		$eContractWaiting['status'] = ContractWaiting::OFFERED;
		$eContractWaiting['offeredUntil'] = date('Y-m-d', \Clock::shift('+'.ContractWaiting::OFFER_DAYS.' days'));

		// Par le Lib sans `offer()` : il recompte les places du contrat et écrit à l'adhérent, et le banc ne pose que
		// l'état d'une place proposée
		ContractWaitingLib::update($eContractWaiting, ['status', 'offeredUntil']);

		return $eContractWaiting;

	}

	/**
	 * Une fiche par compte et par structure (`UNIQUE structure, user`) : celle du témoin, quand le décor la porte, se reprend.
	 * `$email` : l'adresse d'une fiche sans compte, où le bureau invite.
	 */
	private function createCustomer(\user\User $eUser = new \user\User(), ?string $email = NULL): \selling\Customer {

		if($eUser->notEmpty()) {

			$eCustomer = \selling\CustomerLib::getByUserAndStructure($eUser, $this->eStructure);

			if($eCustomer->notEmpty()) {
				return $eCustomer;
			}

		}

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'user' => $eUser,
			'firstName' => 'Adhérent',
			'lastName' => 'du banc '.uniqid(),
			'email' => $email,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build() : il jugerait les noms et les pays saisis, que le banc fixe à des valeurs valides
		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	/** Une fiche active sans compte, à une adresse, que seule `acceptAmapInvite()` laisse inviter. */
	private function createCustomerInvitable(): \selling\Customer {

		// Une adresse du domaine réservé, où rien n'est délivré
		return $this->createCustomer(email: 'banc.'.uniqid().'@example.org');

	}

	/** Une fiche retirée, que seule `acceptAmapRestore()` laisse réintégrer. */
	private function createCustomerRetired(): \selling\Customer {

		$eCustomer = $this->createCustomer();
		$eCustomer['status'] = \selling\Customer::INACTIVE;

		// L'état seul, par le Lib : `amap\CustomerLib::retire()` attend l'adhésion, les permanences et les souscriptions
		// de la fiche, et le banc ne pose que l'état d'une fiche retirée
		\selling\CustomerLib::update($eCustomer, ['status']);

		return $eCustomer;

	}

	private function createShopDate(\shop\Shop $eShop): \shop\Date {

		$eDate = new \shop\Date([
			'shop' => $eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('-1 day')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift('+2 days')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+10 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog',
		]);

		// Sans build() : il jugerait les dates de commande et de livraison saisies, que le banc fixe à des valeurs valides
		\shop\DateLib::create($eDate);

		return $eDate;

	}

	private function createDistribution(): Distribution {

		$eDistribution = new Distribution([
			'amap' => $this->eStructure,
			'shopDate' => $this->createShopDate($this->createShop('Boutique du banc '.uniqid())),
		]);

		// Sans build() : une distribution naît du calendrier de l'AMAP (pose des dates), jamais d'un formulaire qui la
		// décrit
		DistributionLib::create($eDistribution);

		return $eDistribution;

	}

	/** Une date annulée, que seul `acceptRestore()` laisse rétablir. */
	private function createDistributionCanceled(): Distribution {

		$eDistribution = $this->createDistribution();

		// L'état seul, par l'écriture de l'annulation : `cancelCollection()` attend les ventes de la date, lues par
		// `prepareCancelCollection()`, et le banc ne pose que l'état d'une date annulée
		DistributionLib::updateStatusCollection(new \Collection([$eDistribution['id'] => $eDistribution]), Distribution::CANCELED);

		return $eDistribution;

	}

	private function createDuty(): Duty {

		$eDuty = new Duty([
			'distribution' => $this->createDistribution(),
			'point' => new \shop\Point(),
			'name' => 'Poste du banc',
			'places' => 2,
		]);

		// Sans build() : les postes naissent des réglages du collectif (`Configuration.duties`), jamais d'un formulaire
		DutyLib::create($eDuty);

		return $eDuty;

	}

	private function createVolunteer(): Volunteer {

		$eVolunteer = new Volunteer([
			'duty' => $this->createDuty(),
			'customer' => $this->createCustomer(),
		]);

		// Sans build() : l'inscription à une permanence ne porte que le poste et l'adhérent, que le banc pose à F1
		VolunteerLib::create($eVolunteer);

		return $eVolunteer;

	}

	private function createMembership(): Membership {

		$eMembership = new Membership([
			'amap' => $this->eStructure,
			'customer' => $this->createCustomer(),
			'amount' => NULL,
			'method' => new \payment\Method(),
			'startAt' => \Clock::date(),
			'endAt' => date('Y-m-d', \Clock::shift('+1 year')),
			'status' => Membership::VALID,
			'source' => Membership::OFFICE,
			'eConfiguration' => $this->createConfiguration(),
		]);

		// Sans build() : il jugerait le montant et la période saisis, que le banc fixe sans montant, donc sans vente
		MembershipLib::create($eMembership);

		return $eMembership;

	}

	private function createMembershipRequest(): MembershipRequest {

		$eMembershipRequest = new MembershipRequest([
			'amap' => $this->eStructure,
			'firstName' => 'Foyer',
			'lastName' => 'du banc',
			'email' => 'banc.'.uniqid().'@example.org',
			'phone' => '0600000000',
			'status' => MembershipRequest::WAITING,
			'confirmedAt' => \Clock::datetime(),
		]);

		// Par le modèle : `MembershipRequestLib::create()` est le formulaire public, qui écrit la session et envoie le
		// lien de confirmation ; le banc pose la demande confirmée que le bureau traite
		MembershipRequest::model()->insert($eMembershipRequest);

		return $eMembershipRequest;

	}

	private function createReferent(): Referent {

		$eReferent = new Referent([
			'producer' => $this->createProducerOfAmap(),
			'user' => $this->eUserWitness,
		]);

		// Sans build() : le référent se choisit parmi les membres, que le banc fixe à l'administrateur de F1
		ReferentLib::create($eReferent);

		return $eReferent;

	}

	private function createPoint(): \shop\Point {

		$ePoint = new \shop\Point([
			'structure' => $this->eStructure,
			'name' => 'Point du banc '.uniqid(),
			'type' => \shop\Point::PLACE,
			'status' => \shop\Point::ACTIVE,
		]);

		// Sans build() : il jugerait le nom et le type saisis, que le banc fixe à des valeurs valides
		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	/**
	 * `$values` : l'état que le geste exige, posé à l'insertion (une souscription signée, partagée avec le témoin, ou dont
	 * le second a quitté le partage).
	 */
	private function createSubscription(\user\User $eUser = new \user\User(), Contract $eContract = new Contract(), array $values = []): Subscription {

		if($eContract->empty()) {
			$eContract = $this->createContract();
		}

		$eCustomer = $this->createCustomer($eUser);

		$eSubscription = new Subscription($values + [
			'contract' => $eContract,
			'customer' => $eCustomer,
			'customerProducer' => $eCustomer,
			'shopPoint' => $this->createPoint(),
			'startAt' => $eContract['startAt'],
			'endAt' => $eContract['endAt'],
			'status' => Subscription::DRAFT,
		]);

		// Par le modèle : `SubscriptionLib::create()` est le parcours d'inscription, qui verrouille le contrat et pose
		// les distributions ; le banc ne rejoue que la ligne de la souscription
		Subscription::model()->insert($eSubscription);

		return $eSubscription;

	}

	private function createSubscriptionDistribution(): SubscriptionDistribution {

		$eSubscriptionDistribution = new SubscriptionDistribution([
			'subscription' => $this->createSubscription(),
			'distribution' => $this->createDistribution(),
		]);

		// Sans build() : la ligne naît de la souscription (`SubscriptionLib::create()`), jamais d'un formulaire
		SubscriptionDistributionLib::create($eSubscriptionDistribution);

		return $eSubscriptionDistribution;

	}

	/** `$eUser` : le compte de l'adhérent, qui seul retire son invitation (`Customer::canPublic()`). */
	private function createSubscriptionInvitation(\user\User $eUser = new \user\User()): SubscriptionInvitation {

		$eSubscriptionInvitation = new SubscriptionInvitation([
			'subscription' => $this->createSubscription($eUser),
			'email' => 'banc.'.uniqid().'@example.org',
			'pickup' => SubscriptionInvitation::ALTERNATE,
			'payment' => SubscriptionInvitation::HOLDER,
			'status' => SubscriptionInvitation::SENT,
			'expiresAt' => date('Y-m-d', \Clock::shift('+7 days')),
		]);

		// Par le modèle : `SubscriptionInvitationLib::create()` pose le jeton et envoie l'invitation, que le banc ne
		// rejoue pas
		SubscriptionInvitation::model()->insert($eSubscriptionInvitation);

		return $eSubscriptionInvitation;

	}

	private function createSubscriptionPayment(Subscription $eSubscription = new Subscription()): SubscriptionPayment {

		$eSubscriptionPayment = new SubscriptionPayment([
			'subscription' => $eSubscription->empty() ? $this->createSubscription() : $eSubscription,
			'position' => 1,
			'dueAt' => \Clock::date(),
			'amount' => 10.0,
		]);

		// Sans build() : l'échéancier naît de la souscription, jamais d'un formulaire
		SubscriptionPaymentLib::create($eSubscriptionPayment);

		return $eSubscriptionPayment;

	}

	/**
	 * Un arrêt dont la souscription retient la date qu'il nomme, à venir : seul un arrêt qui retire encore un panier
	 * attend une réponse (`SubscriptionRequest::acceptWait()`).
	 */
	private function createSubscriptionRequestServed(SubscriptionRequest $eSubscriptionRequest): SubscriptionRequest {

		// Sans build() : la date tenue naît du calendrier de la structure qui livre, jamais d'un formulaire
		DistributionHolderLib::create(new DistributionHolder([
			'distribution' => $eSubscriptionRequest['distribution'],
			'producer' => $eSubscriptionRequest['subscription']['contract']['producer'],
			'status' => DistributionHolder::ACTIVE,
		]));

		// Sans build() : la ligne naît de la souscription (`SubscriptionDistributionLib::createBySubscription()`), jamais d'un formulaire
		SubscriptionDistributionLib::create(new SubscriptionDistribution([
			'subscription' => $eSubscriptionRequest['subscription'],
			'distribution' => $eSubscriptionRequest['distribution'],
		]));

		return $eSubscriptionRequest;

	}

	/**
	 * `$eUser` : le compte de l'adhérent, qui seul retire sa demande (`Customer::canPublic()`). `$eContract` et `$values` :
	 * comme `createSubscription()`.
	 */
	private function createSubscriptionRequest(\user\User $eUser = new \user\User(), Contract $eContract = new Contract(), array $values = []): SubscriptionRequest {

		$eSubscriptionRequest = new SubscriptionRequest([
			'subscription' => $this->createSubscription($eUser, $eContract, $values),
			'type' => SubscriptionRequest::STOP,
			'status' => SubscriptionRequest::WAITING,
			'distribution' => $this->createDistribution(),
		]);

		// Par le modèle : `SubscriptionRequestLib::create()` verrouille la souscription et prévient le producteur, que
		// le banc ne rejoue pas
		SubscriptionRequest::model()->insert($eSubscriptionRequest);

		return $eSubscriptionRequest;

	}

}
?>
