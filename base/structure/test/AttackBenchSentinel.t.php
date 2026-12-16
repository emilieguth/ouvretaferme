<?php
namespace structure;

require_once __DIR__.'/PageReplayFixture.php';

/**
 * Les routes d'écriture des pages du produit que les bancs d'attaque jugent (chantier open-source, lot 15b) : chaque
 * route d'un fichier de pages qui accepte `POST`, `PUT`, `DELETE` ou `PATCH`, hors de `configure/` et de `cron/`, est jugée par
 * le banc de son paquet (`<paquet>/test/AttackBench.t.php`, sur `AttackBenchFixture`), ou comptée non jugée avec sa
 * raison. Les lectures d'un élément désigné des paquets à banc se comptent de même, à part.
 *
 * L'inventaire se lit à l'exécution, comme le banc le lit : chaque fichier de pages est inclus, puis ses routes se
 * lisent sur `Page` (`PageReplayFixture::getPageRoutes()`). Ce que le banc juge, il le dit lui-même
 * (`AttackBenchFixture::getJudgment()`), sans être instancié : la sentinelle ne lit que les sources du dépôt.
 *
 * Sept règles :
 * - `notJudged` : les routes non jugées, comptées par fichier de pages dans `NOT_JUDGED`, en cliquet. Une route
 *   d'écriture neuve se fait juger par le banc de son paquet, qui s'écrit sur `AttackBenchFixture` quand le paquet
 *   n'en a pas : le compte ne fait que baisser (décidé le 2026-12-05) ;
 * - `notJudgedRead` : de même pour les lectures d'un élément désigné, les gestes `read` et `update` de `ModulePage`
 *   servis sans verbe d'écriture (`NOT_JUDGED_READ`), dans les seuls paquets qui ont un banc : hors banc, exiger un
 *   banc pour un `->read()` neuf pousserait vers un `->get()` qui charge lui-même son élément ;
 * - `notJudgedGet` : de même pour les routes `->get()` hors des gestes de `ModulePage` des paquets à banc
 *   (`NOT_JUDGED_GET`), qui lisent ce qu'elles chargent elles-mêmes : chacune est rejouée par le banc
 *   (`getGetRoutes()`), ou déclarée dans ses `EXCEPTIONS` dans les cas que dit `AttackBenchFixture` ;
 * - `notAimed` : les routes qui ouvrent la structure de A par un autre champ que `structure` et y désignent autre
 *   chose, que leur banc n'attaque pas encore sur la structure de B (`getStructureFieldsPending()`), comptées par
 *   banc dans `NOT_AIMED` : le compte ne fait que baisser, une route sortant vers `getStructureFields()` ;
 * - `witnessStopped` : les routes jugées dont le témoin s'arrête dans l'action, sans que rien éprouve ce qui suit
 *   (`getWitnessStopped()`), comptées par banc dans `WITNESS_STOPPED` : le compte ne fait que baisser, une route sortant
 *   quand son banc mène le témoin au bout ;
 * - la raison de chaque non-jugée : celle que son banc déclare (`UNJUDGED`, `UNCOVERED`, `OUTSIDE`, un geste que le
 *   banc ne rejoue pas), ou, hors de tout banc, celle de son application dans `UNBENCHED` ;
 * - un module de `MODULES` n'est jugé que si une méthode publique `test*` du banc appelle `attackModule()` sur lui,
 *   et `POSTS`, `getGetRoutes()`, `getCreateRoutes()`, `getTokenRoutes()`, `getAddressRoutes()`, `getGuestRoutes()` et
 *   `getTeamPages()` que si l'une appelle `attackPosts()` : relu dans le source du banc, `use` résolus.
 *
 * Ce qu'elle ne voit pas : une lecture d'un paquet sans banc ; un `match('get')` et un `remote()` hors de `ModulePage`,
 * comptés nulle part ; si un `->get()` déclaré dans `EXCEPTIONS` désigne pourtant un élément, que seule la passe
 * /security de son lot relit ; le formulaire de création servi en `GET` qui lit un parent désigné par l'entrée
 * (`getCreateElement()`), compté nulle part, rejoué quand son banc le déclare dans `getCreateRoutes()` ; les lectures d'un `remote()`, bornées par leur clé et comptées
 * nulle part ; une route jugée échangée contre une route neuve non jugée dans un même fichier, que
 * l'inventaire du banc refuse pourtant dans un paquet à banc (`assertInventory()`) ; les routes de l'API (`*.a.php`),
 * de `configure/` et de `cron/` ; une route servie en `GET` qui écrit, `remote()` compris, que `WriteInGetSentinel` ne
 * lit que sur `->get(` et `->read(`, et sous un nom de `WRITE_METHODS` : `EmailLib::validate()` écrit `verified` hors de
 * sa vue, et une route déclarée `->get([['/chemin', …]], …)` lui échappe (lot L6f du chantier 15b) ; un `quick` jugé
 * sur sa seule première propriété, quand le contrôle qu'il pose change selon la propriété demandée.
 *
 * Lancement : dev/test package=structure file=AttackBenchSentinel
 */
class AttackBenchSentinelTest extends \dev\SentinelTest {

	use PageReplayFixture;

	/**
	 * Les lectures d'élément non jugées des paquets à banc, par fichier de pages, mesurées le 2026-12-07 sur le commit du
	 * lot : 117 dans 45 fichiers. Le 2026-12-12, 40 de plus dans 13 fichiers : main/learning entre au banc, qui compte
	 * dès lors ses lectures, et sa première tranche (lot G209) ne juge que les neuf des inscriptions. La deuxième tranche
	 * en juge 15 de plus, celles des réglages d'une formation et de son encadrement. La troisième en juge 12 de plus,
	 * celles des dates et des avis, la quatrième 7, celles du contenu d'une formation. Le 2026-12-14, le témoin de
	 * l'équipe juge les 6 de l'administration du site (lot 15b-temoin-equipe).
	 */
	const NOT_JUDGED_READ = [
		'accounting/cash/page/register.p.php' => 1,
		'accounting/company/page/admin/nature.p.php' => 2,
		'accounting/company/page/configuration.p.php' => 7,
		'accounting/financialYear/page/selfConsumption.p.php' => 1,
		'accounting/invoicing/page/event.p.php' => 1,
		'accounting/taxReturn/page/index.p.php' => 4,
		'accounting/vat/page/declaration.p.php' => 1,
		'base/structure/page/admin/index.p.php' => 1,
		'commercialisation/external/page/line.p.php' => 1,
		'commercialisation/local/page/admin/index.p.php' => 1,
		'commercialisation/local/page/space.p.php' => 2,
		'commercialisation/payment/page/wallet.p.php' => 3,
		'commercialisation/quotation/page/community.p.php' => 34,
		'commercialisation/quotation/page/quotation.p.php' => 1,
		'commercialisation/selling/page/composition.p.php' => 2,
		'commercialisation/selling/page/invoice.p.php' => 2,
		'commercialisation/selling/page/order.p.php' => 1,
		'commercialisation/selling/page/pdf.p.php' => 1,
		'commercialisation/selling/page/plant.p.php' => 1,
		'commercialisation/shop/page/configuration.p.php' => 1,
		'community/forum/page/badge.p.php' => 1,
		'community/forum/page/board.p.php' => 1,
		'community/forum/page/farm.p.php' => 1,
		'community/forum/page/itinerary.p.php' => 1,
		// update, le panneau d'un groupe de membres de la communauté, qui n'appartient à aucune structure et que les seuls administrateurs de la communauté ouvrent : MemberGroup hors du banc du forum jusqu'au chantier 15b, community/forum/test/MemberGroup.t.php éprouvant chaque rôle et un visiteur
		'community/forum/page/memberGroup.p.php' => 1,
		// update, le panneau d'un projet de saisie de la communauté, commun à toutes les structures (lot L-projets-categorie) : administration réservée à canModerate(), sans témoin modérateur dans le banc du forum ; la page l'ouvre aux seuls administrateurs de la communauté (Project::canWrite()), un projet CODE répondant comme un id inconnu, et community/project/test/Project.t.php éprouve l'équipe, un membre et un projet CODE, admis le 2026-12-12 avec l'accord du chantier open source jusqu'au témoin modérateur du banc
		'community/forum/page/project/project.p.php' => 1,
		'community/forum/page/profile.p.php' => 1,
		'community/forum/page/space.p.php' => 2,
		'community/forum/page/tag.p.php' => 1,
		'production/plant/page/community.p.php' => 4,
		'production/plant/page/criterion.p.php' => 1,
		'production/plant/page/plant.p.php' => 5,
		'production/plant/page/size.p.php' => 2,
		'production/plant/page/variety.p.php' => 2,
		'production/plant/page/varietyRating.p.php' => 3,
		'production/toolbox/page/composition.p.php' => 2,
		'production/toolbox/page/compositionSpecies.p.php' => 1,
		'production/toolbox/page/equipment.p.php' => 3,
		'production/toolbox/page/equipmentReading.p.php' => 1,
		'production/toolbox/page/gauge.p.php' => 2,
		'production/toolbox/page/maintenance.p.php' => 1,
		'production/toolbox/page/maintenanceDone.p.php' => 2,
		'production/toolbox/page/rain.p.php' => 1,
		'production/toolbox/page/waterMeter.p.php' => 2,
		'production/toolbox/page/waterReading.p.php' => 1,
	];

	/**
	 * Les routes `->get()` non jugées des paquets à banc, par fichier de pages, mesurées le 2026-12-07 sur le commit du
	 * lot : 162 dans 46 fichiers. Le 2026-12-12, 72 de plus dans 22 fichiers : main/learning entre au banc, qui compte
	 * dès lors ses routes `->get()`, et sa première tranche (lot G209) ne juge que les quatre de la liste des inscrits
	 * d'une date. La deuxième tranche en juge 7 de plus, celles de la fiche et de l'éditeur d'une formation. La
	 * troisième juge le téléchargement d'une feuille signée, la quatrième celui d'une pièce jointe, la lecture et
	 * l'éditeur d'une leçon, la cinquième 25, celles des pages des formations d'un réseau, du suivi d'une formation et de
	 * la reprise d'un quiz, la sixième 4, celles des certificats d'une date et des réponses à son questionnaire. Le
	 * 2026-12-14, le témoin de l'équipe juge les 9 de l'administration du site (lot 15b-temoin-equipe). Au-dessus de sa ligne, ce qui reste dit s'il attend un lot ou si le banc ne le juge pas.
	 */
	const NOT_JUDGED_GET = [
		'accounting/company/page/admin/proof.p.php' => 2,
		'accounting/journal/page/cashReceiptsBook.p.php' => 1,
		'accounting/journal/page/incomeBook.p.php' => 1,
		'accounting/journal/page/purchaseBook.p.php' => 1,
		'accounting/overview/page/firstMicro.p.php' => 1,
		'accounting/overview/page/index.p.php' => 1,
		'accounting/preaccounting/page/sale.p.php' => 2,
		'accounting/proof/page/index.p.php' => 1,
		'accounting/taxReturn/page/index.p.php' => 12,
		'commercialisation/local/page/space.p.php' => 1,
		'commercialisation/selling/page/admin/external.p.php' => 2,
		'commercialisation/selling/page/compositionSale.p.php' => 1,
		'community/forum/page/catalog.p.php' => 1,
		'community/forum/page/fertilization.p.php' => 1,
		'community/forum/page/help.p.php' => 1,
		'community/forum/page/index.p.php' => 31,
		'community/forum/page/itinerary.p.php' => 2,
		// followers, le panneau des abonnés du compte connecté (lot L-suivre) : sans paramètre, il ne lit que les siens, jamais ceux d'un autre, et ne désigne aucun élément d'une structure ; un visiteur est renvoyé à la connexion (community/forum/test/PanelObject.t.php)
		'community/forum/page/memberFollow.p.php' => 1,
		'community/forum/page/memberMention.p.php' => 1,
		'community/forum/page/mention.p.php' => 2,
		// dont /communaute/projets, l'administration des projets de saisie (lot L-projets-categorie) : administration réservée à canModerate(), sans témoin modérateur dans le banc du forum ; elle ne désigne aucun élément et ne lit que les projets, communs à toutes les structures, sous ProjectSetting::isOpen() et Project::canWrite(), admis le 2026-12-12 avec l'accord du chantier open source jusqu'au témoin modérateur du banc
		'community/forum/page/moderation.p.php' => 6,
		'community/forum/page/notice.p.php' => 2,
		'community/forum/page/photo.p.php' => 1,
		'community/forum/page/profile.p.php' => 1,
		'connector/ediRegister/page/admin/transmission.p.php' => 1,
		'main/learning/page/account.p.php' => 2,
		'main/learning/page/catalog.p.php' => 2,
		'main/learning/page/faq.p.php' => 1,
		'main/learning/page/help.p.php' => 5,
		'main/learning/page/mine.p.php' => 1,
		// more, la suite des avis d'une formation du catalogue public, lisible par tout compte : B la lit à bon droit, et le banc, qui y verrait une brèche, ne la juge pas ; elle n'attend aucun lot
		'main/learning/page/review.p.php' => 1,
		'main/learning/page/tutorial.p.php' => 1,
		'production/planning/page/absence.p.php' => 2,
		'production/planning/page/harvestDay.p.php' => 2,
		'production/planning/page/harvestWeek.p.php' => 7,
		'production/planning/page/taskDay.p.php' => 7,
		'production/planning/page/taskDetail.p.php' => 4,
		'production/planning/page/taskWeek.p.php' => 17,
		'production/planning/page/taskYear.p.php' => 5,
		'production/planning/page/timeDay.p.php' => 5,
		'production/plant/page/community.p.php' => 1,
		'production/plant/page/csv.p.php' => 2,
		'production/plant/page/forecast.p.php' => 5,
		'production/plant/page/pdf.p.php' => 1,
		'production/toolbox/page/catalog.p.php' => 2,
		'production/toolbox/page/composition.p.php' => 12,
		'production/toolbox/page/compositionSale.p.php' => 1,
		'production/toolbox/page/density.p.php' => 1,
		'production/toolbox/page/equipment.p.php' => 1,
		'production/toolbox/page/fertilization.p.php' => 2,
		'production/toolbox/page/rain.p.php' => 2,
		'production/toolbox/page/tool.p.php' => 1,
		'production/toolbox/page/treatment.p.php' => 4,
		'production/toolbox/page/waterReading.p.php' => 2,
	];

	/** Les verbes HTTP d'une route d'écriture. */
	const WRITING = ['POST', 'PUT', 'DELETE', 'PATCH'];

	/**
	 * Les routes d'écriture non jugées, par fichier de pages, mesurées le 2026-12-07 sur le commit du lot : 1 050 dans 274 fichiers.
	 * Le 2026-12-14, 24 de moins : les 22 de l'administration des formations, que juge le témoin de l'équipe, et la
	 * connexion et la création d'un compte, rejouées sans compte (lot 15b-temoin-equipe).
	 */
	const NOT_JUDGED = [
		'accounting/account/page/index.p.php' => 1,
		'accounting/asset/page/ancillary.p.php' => 1,
		'accounting/asset/page/expense.p.php' => 2,
		'accounting/asset/page/index.p.php' => 1,
		'accounting/asset/page/recovery.p.php' => 1,
		'accounting/bank/page/account.p.php' => 1,
		'accounting/bank/page/cashflow.p.php' => 1,
		'accounting/bank/page/reconciliation.p.php' => 1,
		'accounting/cash/page/cash.p.php' => 1,
		'accounting/cash/page/register.p.php' => 1,
		'accounting/cash/page/transaction.p.php' => 1,
		'accounting/company/page/accountingHelp.p.php' => 1,
		'accounting/company/page/admin/nature.p.php' => 5,
		'accounting/company/page/admin/proof.p.php' => 1,
		'accounting/company/page/configuration.p.php' => 2,
		'accounting/company/page/public.p.php' => 1,
		'connector/edi/page/taxReturn.p.php' => 2,
		'accounting/financialYear/page/allocation.p.php' => 1,
		'accounting/financialYear/page/archives.p.php' => 1,
		'accounting/financialYear/page/fec.p.php' => 4,
		'accounting/financialYear/page/index.p.php' => 3,
		'accounting/financialYear/page/pdf.p.php' => 1,
		'accounting/financialYear/page/selfConsumption.p.php' => 6,
		'accounting/journal/page/operation.p.php' => 1,
		'accounting/journal/page/pattern.p.php' => 1,
		'accounting/loan/page/index.p.php' => 1,
		'accounting/preaccounting/page/purchase.p.php' => 5,
		'accounting/preaccounting/page/sale.p.php' => 1,
		'accounting/projection/page/investment.p.php' => 1,
		'accounting/proof/page/proof.p.php' => 4,
		'accounting/taxReturn/page/index.p.php' => 21,
		'accounting/thirdParty/page/index.p.php' => 2,
		'accounting/training/page/farm.p.php' => 1,
		'accounting/vat/page/vat.p.php' => 1,
		'base/block/page/block.p.php' => 8,
		'base/dashboard/page/preference.p.php' => 4,
		'base/entry/page/entry.p.php' => 3,
		'base/hr/page/absence.p.php' => 5,
		'base/hr/page/presence.p.php' => 3,
		'base/hr/page/teammate.p.php' => 2,
		'base/hr/page/workingTime.p.php' => 1,
		'base/mail/page/contact.p.php' => 8,
		'base/mail/page/customize.p.php' => 3,
		'base/media/page/index.p.php' => 6,
		'base/network/page/person.p.php' => 3,
		'base/network/page/producer.p.php' => 5,
		'base/network/page/producerPerson.p.php' => 1,
		'base/note/page/note.p.php' => 8,
		'base/note/page/notebook.p.php' => 4,
		'base/notification/page/notification.p.php' => 2,
		'base/portability/page/request.p.php' => 3,
		'base/sandbox/page/copy.p.php' => 1,
		'base/sandbox/page/origin.p.php' => 2,
		// delete, la route signée par laquelle la production ferme une structure de test du bac à sable (P42) : le banc ne juge que les routes à jeton ou ouvertes à tous (base/structure/test/AttackBenchFixture.php:348-371), pas un en-tête signé ; base/sandbox/test/OriginDelete.t.php en joue les attaques, autre compte, autre demande, copie de formation, structure absente ou fermée, et la route sans signature, décidé le 2026-12-12
		'base/sandbox/page/remote/origin.p.php' => 6,
		'base/sandbox/page/request.p.php' => 2,
		'base/structure/page/admin/index.p.php' => 2,
		'base/structure/page/betaAmap.p.php' => 1,
		'base/structure/page/invite.p.php' => 1,
		'base/structure/page/structure.p.php' => 1,
		'base/user/page/admin/agent.p.php' => 1,
		'base/user/page/admin/avatarUpload.p.php' => 2,
		'base/user/page/admin/ban.p.php' => 3,
		'base/user/page/admin/connection.p.php' => 3,
		'base/user/page/admin/index.p.php' => 3,
		'base/user/page/avatar.p.php' => 3,
		'base/user/page/avatarUpload.p.php' => 4,
		'base/user/page/close.p.php' => 3,
		'base/user/page/forgotten.p.php' => 2,
		'base/user/page/log.p.php' => 8,
		'base/user/page/settings.p.php' => 5,
		'base/user/page/signUp.p.php' => 5,
		'base/user/page/tab.p.php' => 3,
		'base/user/page/tos.p.php' => 2,
		'base/user/page/update.p.php' => 3,
		'base/user/page/verify.p.php' => 1,
		'commercialisation/amap/page/contractWaiting.p.php' => 1,
		'commercialisation/amap/page/membershipRequest.p.php' => 1,
		'commercialisation/amap/page/subscription.p.php' => 4,
		'commercialisation/amap/page/subscriptionInvitation.p.php' => 3,
		'commercialisation/amap/page/subscriptionRequest.p.php' => 1,
		'commercialisation/external/page/line.p.php' => 1,
		'commercialisation/local/page/admin/index.p.php' => 3,
		'commercialisation/local/page/connection.p.php' => 1,
		'commercialisation/local/page/public.p.php' => 1,
		'commercialisation/pass/page/delivery.p.php' => 1,
		'commercialisation/pass/page/pass.p.php' => 1,
		'commercialisation/payment/page/payment.p.php' => 2,
		'commercialisation/payment/page/wallet.p.php' => 2,
		'commercialisation/quotation/page/community.p.php' => 27,
		'commercialisation/quotation/page/contribute.p.php' => 3,
		'commercialisation/quotation/page/quotation.p.php' => 1,
		'commercialisation/quotation/page/response.p.php' => 3,
		'commercialisation/quotation/page/suggestion.p.php' => 1,
		'commercialisation/selling/page/invoice.p.php' => 5,
		'commercialisation/shop/page/configuration.p.php' => 2,
		'commercialisation/shop/page/index.p.php' => 4,
		// query et departments, les suggestions et le choix du département des aides agricoles en POST, qui n'écrivent que le débit forum-aid-query et ne désignent aucun élément d'une structure, admises le 2026-12-07 avec l'accord du chantier open source jusqu'au banc du forum (plan de 15b)
		'community/forum/page/aid.p.php' => 2,
		'community/forum/page/badge.p.php' => 3,
		'community/forum/page/board.p.php' => 4,
		'community/forum/page/catalog.p.php' => 1,
		'community/forum/page/density.p.php' => 1,
		'community/forum/page/farm.p.php' => 1,
		'community/forum/page/fertilization.p.php' => 4,
		'community/forum/page/follow.p.php' => 2,
		// doCreate et doDelete, ranger un membre dans un groupe de la communauté et l'en retirer : le groupe n'appartient à aucune structure et seuls les administrateurs de la communauté le touchent, GroupMember hors du banc du forum jusqu'au chantier 15b, community/forum/test/MemberGroup.t.php éprouvant chaque rôle et un visiteur
		'community/forum/page/groupMember.p.php' => 2,
		'community/forum/page/itinerary.p.php' => 3,
		'community/forum/page/map.p.php' => 4,
		// doFollow et doUnfollow, suivre un membre de la communauté et ne plus le suivre (lot L-suivre) : n'écrivent que le suivi du compte connecté, sans structure ni élément d'une structure, comme follow.p.php ; un compte fermé, un membre non montré, soi-même et le double envoi sont refusés par community/forum/test/MemberFollow.t.php, déclarées dans OUTSIDE du banc du forum
		'community/forum/page/memberFollow.p.php' => 2,
		// doCreate, doUpdate et doDelete d'un groupe de membres de la communauté, hors de toute structure, aux seuls administrateurs de la communauté : MemberGroup hors du banc du forum jusqu'au chantier 15b, community/forum/test/MemberGroup.t.php éprouvant chaque rôle et un visiteur
		'community/forum/page/memberGroup.p.php' => 3,
		'community/forum/page/moderator.p.php' => 2,
		'community/forum/page/notice.p.php' => 3,
		'community/forum/page/poll.p.php' => 3,
		// doCreate, la réponse à un sujet : une création, sans élément désigné ($gesturesElsewhere d'AttackBenchFixture), restée hors du banc du forum quand Post y est entré le 2026-12-07 avec l'accord du chantier open source : la rejouer par getCreateRoutes() demande de viser ses deux parents, un sujet ou un instantané
		'community/forum/page/post.p.php' => 1,
		'community/forum/page/profile.p.php' => 6,
		// doCreate et doUpdate d'une application de Construire, puis doStar et doUnstar, l'étoile du compte connecté sur une
		// application qu'il lit, qui n'écrit que la sienne comme le suivi de follow.p.php : les quatre gestes de
		// build.p.php, passés à ce fichier par L-construire-unifie (2026-12-12) sans gagner de route. Couverts aujourd'hui
		// par community/project/test/Application.t.php (testAStarKeepsAnApplicationAndCountsOnce,
		// testAnApplicationOfAClosedSpaceTakesNoStar, testOnlyTheAuthorChangesTheType), qui refusent le visiteur, l'autre
		// compte, l'application retirée, le salon fermé et le double envoi, sans ligne écrite ni compteur monté ; admis le
		// 2026-12-10 avec l'accord du chantier open source jusqu'au banc du forum
		'community/forum/page/project/application.p.php' => 4,
		// doCreate, doUpdate et doUpdateStatus d'une contribution de Construire (lot L-contributions, 2026-12-14) : la
		// contribution, son projet CODE et son sujet, la pull request que seul son auteur pose une fois la contribution
		// retenue, et le statut que seule l'équipe pose (ModeratorLib::isAdmin()). Couverts par
		// community/project/test/Contribution.t.php (testAContributionIsRefusedWithoutItsRequirements,
		// testTheTeamSetsTheStatusAndTheAuthorThePullRequest), qui refusent l'auteur sur le statut, l'équipe sur la pull
		// request, la pull request d'une contribution à l'étude et une contribution incomplète, sans ligne écrite
		'community/forum/page/project/contribution.p.php' => 3,
		// doCreate, doUpdate et doDelete d'un projet de saisie de la communauté, commun à toutes les structures (lot L-projets-categorie) : administration réservée à canModerate(), sans témoin modérateur dans le banc du forum ; type posé à ENTRY par le serveur, projet CODE refusé comme un id inconnu, et community/project/test/Project.t.php (testManage) refuse un membre, un projet CODE, une catégorie à nature, des dates figées et la suppression d'un projet rejoint, sans ligne écrite, admis le 2026-12-12 avec l'accord du chantier open source jusqu'au témoin modérateur du banc
		'community/forum/page/project/project.p.php' => 3,
		'community/forum/page/report.p.php' => 3,
		// doCreate et doLift, suspendre la participation d'un membre et lever la suspension (L2c-sanctions) : couverts aujourd'hui par community/moderation/test/Sanction.t.php (testAnAdminSuspendsThenLifts, testEachRefusalIsNamed), admis le 2026-12-07 avec l'accord du chantier open source jusqu'au banc du forum, avant l'ouverture de la communauté
		'community/forum/page/sanction.p.php' => 2,
		'community/forum/page/showcase.p.php' => 2,
		'community/forum/page/space.p.php' => 4,
		'community/forum/page/tag.p.php' => 4,
		// query, les suggestions de la loupe en POST, qui n'écrivent que le débit forum-member-search, admise le 2026-12-06 avec l'accord du chantier open source jusqu'au banc du forum (plan de 15b)
		'community/forum/page/topic.p.php' => 2,
		'connector/brevo/page/inbound.p.php' => 1,
		'connector/brevo/page/webhook.p.php' => 1,
		'connector/ediRegister/page/admin/transmission.p.php' => 1,
		'connector/enableBanking/page/connection.p.php' => 6,
		'connector/mailjet/page/webhook.p.php' => 1,
		'connector/pdp/page/address.p.php' => 7,
		'connector/pdp/page/index.p.php' => 1,
		'connector/pdp/page/partner.p.php' => 1,
		'connector/stripe/page/public.p.php' => 2,
		'connector/stripe/page/refund.p.php' => 3,
		'connector/stripe/page/stripe.p.php' => 2,
		'connector/sumup/page/card.p.php' => 5,
		'connector/sumup/page/public.p.php' => 3,
		'connector/sumup/page/reader.p.php' => 4,
		'connector/sumup/page/readerCheckout.p.php' => 9,
		'connector/zoom/page/guest.p.php' => 2,
		'framework/api/page/admin/index.p.php' => 4,
		'framework/api/page/admin/request.p.php' => 2,
		'framework/api/page/authorize.p.php' => 1,
		'framework/api/page/index.p.php' => 1,
		'framework/api/page/request.p.php' => 2,
		'framework/api/page/token.p.php' => 2,
		'framework/dev/page/admin/index.p.php' => 2,
		'framework/editor/page/index.p.php' => 3,
		'framework/util/page/form.p.php' => 1,
		'internal/agent/page/pickup.p.php' => 4,
		'internal/agent/page/query.p.php' => 4,
		'internal/agent/page/review.p.php' => 1,
		'internal/communication/page/admin/note.p.php' => 3,
		'internal/communication/page/webinaire.p.php' => 2,
		'internal/data/page/admin/accountingHelp.p.php' => 5,
		'internal/data/page/admin/pdpHistory.p.php' => 1,
		'internal/mycelium/page/order.p.php' => 2,
		'main/analyze/page/cultivation.p.php' => 2,
		'main/analyze/page/report.p.php' => 5,
		// doStep et doCall du diagnostic de positionnement (2026-12-13) : le réseau vient du fqn de l'adresse, où le banc ne pose rien, et la route n'écrit que le diagnostic du compte connecté, sans id ni structure dans la requête ; déclarées dans OUTSIDE du banc de main/learning : B y écrit le sien à bon droit, rien de A n'est à refuser
		'main/learning/page/diagnostic.p.php' => 2,
		'main/main/page/error.p.php' => 2,
		'main/main/page/index.p.php' => 1,
		'main/main/page/maintenance.p.php' => 2,
		'main/main/page/place.p.php' => 4,
		'main/main/page/yesterday.p.php' => 1,
		'internal/yesterday/page/admin.p.php' => 1,
		'internal/yesterday/page/login.p.php' => 1,
		'internal/yesterday/page/open.p.php' => 1,
		'main/subscription/page/admin/history.p.php' => 3,
		'main/subscription/page/discord.p.php' => 1,
		'main/subscription/page/index.p.php' => 3,
		'main/website/page/manage.p.php' => 5,
		'main/website/page/menu.p.php' => 5,
		'main/website/page/news.p.php' => 6,
		'main/website/page/public.p.php' => 3,
		'main/website/page/webpage.p.php' => 5,
		'production/aid/page/admin/aid.p.php' => 13,
		'production/aid/page/admin/aidLink.p.php' => 2,
		'production/aid/page/admin/aidOrganization.p.php' => 2,
		'production/aid/page/admin/aidPiece.p.php' => 3,
		'production/aid/page/admin/aidStep.p.php' => 3,
		'production/aid/page/admin/area.p.php' => 2,
		'production/aid/page/admin/deposit.p.php' => 2,
		'production/aid/page/admin/edition.p.php' => 3,
		'production/aid/page/admin/organization.p.php' => 2,
		'production/aid/page/admin/source.p.php' => 4,
		'production/aid/page/admin/watch.p.php' => 2,
		'production/aid/page/aid.p.php' => 2,
		'production/aid/page/answer.p.php' => 1,
		'production/aid/page/remote/deposit.p.php' => 1,
		'production/aid/page/report.p.php' => 1,
		'production/gallery/page/photo.p.php' => 3,
		'production/map/page/admin/decorUpload.p.php' => 3,
		'production/map/page/bed.p.php' => 13,
		'production/map/page/configuration.p.php' => 9,
		'production/map/page/decor.p.php' => 7,
		'production/map/page/decorBuilding.p.php' => 3,
		'production/map/page/decorLayer.p.php' => 3,
		'production/map/page/decorObject.p.php' => 3,
		'production/map/page/decorUpload.p.php' => 2,
		'production/map/page/onboarding.p.php' => 1,
		'production/map/page/plot.p.php' => 9,
		'production/map/page/zone.p.php' => 6,
		'production/planning/page/dashboard.p.php' => 6,
		'production/planning/page/harvestWeek.p.php' => 6,
		'production/planning/page/taskDay.p.php' => 23,
		'production/planning/page/taskDetail.p.php' => 3,
		'production/planning/page/taskWeek.p.php' => 33,
		'production/planning/page/taskYear.p.php' => 5,
		'production/planning/page/timeDay.p.php' => 5,
		'production/plant/page/community.p.php' => 3,
		'production/plant/page/criterion.p.php' => 1,
		'production/plant/page/forecast.p.php' => 8,
		'production/plant/page/index.p.php' => 1,
		'production/plant/page/plant.p.php' => 5,
		'production/plant/page/size.p.php' => 3,
		'production/plant/page/variety.p.php' => 2,
		'production/sequence/page/crop.p.php' => 3,
		'production/sequence/page/flow.p.php' => 10,
		'production/sequence/page/index.p.php' => 1,
		'production/sequence/page/sequence.p.php' => 10,
		'production/series/page/comment.p.php' => 3,
		'production/series/page/copy.p.php' => 2,
		'production/series/page/csv.p.php' => 2,
		'production/series/page/cultivation.p.php' => 3,
		'production/series/page/dashboard.p.php' => 3,
		'production/series/page/gardenChairs.p.php' => 1,
		'production/series/page/index.p.php' => 2,
		'production/series/page/place.p.php' => 12,
		// doIgnoreImportAnnual, « Ignorer » du bloc des séries annuelles à reprendre en tête du plan de culture (L97), réservé à qui gère la structure (canManage()), la saison bornée par validateSeason() et seule écrite, ajoutée sous verrou aux saisons ignorées de map\Configuration : production/series/test/ImportAnnual.t.php joue le refus de l'administrateur d'une autre structure du décor, sans rien écrire dans F1 (testIgnoreRefused), admis le 2026-12-12, jusqu'au banc de production/series
		'production/series/page/series.p.php' => 24,
		'production/series/page/task.p.php' => 23,
		'production/series/page/view.p.php' => 1,
		'production/toolbox/page/catalog.p.php' => 1,
		'production/toolbox/page/composition.p.php' => 8,
		'production/toolbox/page/compositionLine.p.php' => 5,
		'production/toolbox/page/compositionSale.p.php' => 1,
		'production/toolbox/page/compositionSpecies.p.php' => 6,
		'production/toolbox/page/compositionWeek.p.php' => 1,
		'production/toolbox/page/density.p.php' => 1,
		'production/toolbox/page/equipment.p.php' => 5,
		'production/toolbox/page/equipmentReading.p.php' => 3,
		'production/toolbox/page/favorite.p.php' => 1,
		'production/toolbox/page/fertilization.p.php' => 4,
		'production/toolbox/page/gauge.p.php' => 5,
		'production/toolbox/page/maintenance.p.php' => 6,
		'production/toolbox/page/maintenanceConfiguration.p.php' => 1,
		'production/toolbox/page/maintenanceDone.p.php' => 4,
		'production/toolbox/page/rain.p.php' => 4,
		'production/toolbox/page/tool.p.php' => 1,
		'production/toolbox/page/treatment.p.php' => 2,
		'production/toolbox/page/waterConfiguration.p.php' => 1,
		'production/toolbox/page/waterMeter.p.php' => 6,
		'production/toolbox/page/waterReading.p.php' => 3,
		'production/work/page/action.p.php' => 5,
		'production/work/page/category.p.php' => 4,
		'production/work/page/method.p.php' => 5,
		'production/work/page/supplier.p.php' => 6,
		'production/work/page/tool.p.php' => 12,
	];

	/**
	 * Les routes qu'un banc n'attaque pas encore sur la structure de B, par banc, mesurées le 2026-12-07 sur le commit
	 * du lot : 3 dans 2 bancs.
	 */
	const NOT_AIMED = [
		'commercialisation/amap/test/AttackBench.t.php' => 2,
		'community/forum/test/AttackBench.t.php' => 1,
	];

	/**
	 * Les routes dont le témoin s'arrête dans l'action, par banc, mesurées le 2026-12-07 sur le commit du lot :
	 * 15 dans 5 bancs. Le 2026-12-09, une de plus dans le banc des produits, publié : l'offre des variantes ne se
	 * retire qu'avec le package des abonnements, fermé, dont la sous-classe du banc mène le témoin au bout.
	 */
	const WITNESS_STOPPED = [
		'accounting/cash/test/AttackBench.t.php' => 1,
		'accounting/financialYear/test/AttackBench.t.php' => 1,
		'accounting/proof/test/AttackBench.t.php' => 2,
		'base/product/test/AttackBench.t.php' => 1,
		'commercialisation/quotation/test/AttackBench.t.php' => 2,
		'commercialisation/selling/test/AttackBench.t.php' => 9,
	];

	/**
	 * Hors de tout banc, la raison de ne pas juger les routes d'écriture, par application.
	 */
	const UNBENCHED = [
		'base' => 'aucun banc dans le paquet : les paquets de base/ entrent au banc en L6 du chantier 15b',
		'production' => 'aucun banc dans le paquet : les paquets de production/ entrent au banc en L6 du chantier 15b',
		'main' => 'aucun banc dans le paquet : main/learning a le seul banc de main/ (main/learning/test/AttackBench.t.php), aucune tranche du chantier 15b ne prend encore les autres paquets de main/',
		'connector' => 'aucun banc dans le paquet : aucune tranche du chantier 15b ne prend encore connector/',
		'internal' => 'aucun banc dans le paquet : aucune tranche du chantier 15b ne prend encore internal/',
		'framework' => 'aucun banc dans le paquet : aucune tranche du chantier 15b ne prend encore les pages du cadriciel',
	];

	/** @var string[] les routes non jugées sans raison, `chemin:route (banc)` */
	private array $unreasoned = [];

	/** @var array<string, int> les applications qui ont des routes d'écriture hors de tout banc */
	private array $unbenched = [];

	/** @var string[] les modules et routes `POSTS` déclarés qu'aucune méthode de test ne rejoue */
	private array $unplayed = [];

	public function init() {

		$benches = self::getBenches();

		$files = [];

		foreach(\dev\SentinelLib::getFiles('.p.php') as $file => $path) {

			if(
				str_contains($file, '/configure/') === FALSE and
				str_contains($file, '/cron/') === FALSE
			) {
				$files[] = $file;
			}

		}

		foreach($this->getPageRoutes($files) as $route) {

			$bench = self::getBench($benches, $route['file']);

			// Un banc que la copie publiée retire laisse ses pages sans banc : elles ne se jugent que dans le dépôt de l'équipe
			if($bench === NULL and self::isBenchRemovedByExport($route['file'])) {
				continue;
			}

			if(array_intersect((array)$route['methods'], self::WRITING) !== []) {
				$rule = 'notJudged';
			} else if(in_array($route['gesture'], self::$gesturesRead, TRUE) and $bench !== NULL) {
				$rule = 'notJudgedRead';
			} else if(self::isGet($route) and $bench !== NULL) {
				$rule = 'notJudgedGet';
			} else {
				continue;
			}

			if($bench === NULL) {

				$application = strstr($route['file'], '/', TRUE);
				$this->unbenched[$application] = ($this->unbenched[$application] ?? 0) + 1;

				$reason = self::UNBENCHED[$application] ?? '';

			} else {
				$reason = $benches[$bench]->getMethod('getJudgment')->invoke(NULL, $route);
			}

			if($reason === NULL) {
				continue;
			}

			// Un nom de route peut porter un `:`, où le cliquet coupe le chemin de ce qu'il compte
			$name = str_replace(':', '#', $route['name']);

			$this->addFound($rule, $route['file'], [$name]);

			if($reason === '') {
				$this->unreasoned[] = $route['file'].':'.$name.($bench === NULL ? '' : ' ('.$bench.')');
			}

		}

		foreach($benches as $bench) {

			$file = substr($bench->getFileName(), strlen(\dev\SentinelLib::getRoot()) + 1);
			$played = self::getPlayed(\dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/'.$file)));

			foreach($bench->getConstant('MODULES') as $module) {

				if(in_array(strtolower(ltrim($module, '\\')), $played['modules'], TRUE) === FALSE) {
					$this->unplayed[] = $file.' : '.$module;
				}

			}

			if($bench->getConstant('POSTS') !== [] and $played['posts'] === FALSE) {
				$this->unplayed[] = $file.' : POSTS';
			}

			if($bench->getMethod('getGetRoutes')->invoke(NULL) !== [] and $played['posts'] === FALSE) {
				$this->unplayed[] = $file.' : getGetRoutes()';
			}

			if($bench->getMethod('getCreateRoutes')->invoke(NULL) !== [] and $played['posts'] === FALSE) {
				$this->unplayed[] = $file.' : getCreateRoutes()';
			}

			if($bench->getMethod('getTokenRoutes')->invoke(NULL) !== [] and $played['posts'] === FALSE) {
				$this->unplayed[] = $file.' : getTokenRoutes()';
			}

			if($bench->getMethod('getAddressRoutes')->invoke(NULL) !== [] and $played['posts'] === FALSE) {
				$this->unplayed[] = $file.' : getAddressRoutes()';
			}

			if($bench->getMethod('getGuestRoutes')->invoke(NULL) !== [] and $played['posts'] === FALSE) {
				$this->unplayed[] = $file.' : getGuestRoutes()';
			}

			if($bench->getMethod('getTeamPages')->invoke(NULL) !== [] and $played['posts'] === FALSE) {
				$this->unplayed[] = $file.' : getTeamPages()';
			}

			// Un nom de route peut porter un `:`, où le cliquet coupe le chemin de ce qu'il compte
			$pending = array_map(fn(string $key) => str_replace(':', '#', $key), array_keys($bench->getMethod('getStructureFieldsPending')->invoke(NULL)));
			$this->addFound('notAimed', $file, $pending);

			$stopped = array_map(fn(string $key) => str_replace(':', '#', $key), array_keys($bench->getMethod('getWitnessStopped')->invoke(NULL)));
			$this->addFound('witnessStopped', $file, $stopped);

		}

	}

	public function testJudged(): void {
		$this->assertRatchet('notJudged', self::getDeclared(self::NOT_JUDGED), 'route d\'écriture qu\'aucun banc d\'attaque ne juge, au-delà de ce que compte la déclaration : la faire juger par le banc de son paquet, <paquet>/test/AttackBench.t.php, à écrire sur structure\AttackBenchFixture quand le paquet n\'en a pas ; la déclaration ne fait que baisser');
	}

	public function testJudgedRead(): void {
		$this->assertRatchet('notJudgedRead', self::getDeclared(self::NOT_JUDGED_READ), 'lecture d\'un élément (geste read ou update de ModulePage) qu\'aucun banc d\'attaque ne juge, au-delà de ce que compte la déclaration : la faire juger par le banc de son paquet, qui rejoue les lectures par replaysReads() et fabrique l\'élément lu ; la déclaration ne fait que baisser');
	}

	public function testJudgedGet(): void {
		$this->assertRatchet('notJudgedGet', self::getDeclared(self::NOT_JUDGED_GET), 'route ->get() qu\'aucun banc d\'attaque ne juge, au-delà de ce que compte la déclaration : la rejouer par getGetRoutes() du banc de son paquet, sur l\'élément qu\'elle charge ou sur la structure postée, par getAddressRoutes() quand elle les lit dans son adresse, ou la déclarer dans ses EXCEPTIONS avec sa raison dans les cas que dit AttackBenchFixture ; la déclaration ne fait que baisser');
	}

	public function testAimed(): void {
		$this->assertRatchet('notAimed', self::NOT_AIMED, 'route qui ouvre la structure de A par un autre champ que `structure` sans que son banc l\'attaque sur la structure de B, au-delà de ce que compte la déclaration : la viser par getStructureFields() du banc ; la déclaration ne fait que baisser');
	}

	public function testWitnessStopped(): void {
		$this->assertRatchet('witnessStopped', self::WITNESS_STOPPED, 'route dont le témoin s\'arrête dans l\'action, au-delà de ce que compte la déclaration : lui donner dans le banc la saisie ou l\'état qui manque (INPUTS, ELEMENTS), et tenir un service extérieur par un double ; la déclaration ne fait que baisser');
	}

	public function testReason(): void {

		$this->assertEquals([], $this->unreasoned, 'route d\'écriture ou lecture d\'un élément non jugée sans raison : la déclarer dans le banc de son paquet (UNJUDGED, UNCOVERED, OUTSIDE), ou la faire juger : '.implode(' · ', $this->unreasoned));

		$missing = array_keys(array_diff_key($this->unbenched, self::UNBENCHED));
		// Une application que la copie publiée retire (`connector/`) n'y a plus de route : sa raison se juge dans le dépôt de l'équipe
		$stale = array_values(array_filter(array_keys(array_diff_key(self::UNBENCHED, $this->unbenched)), fn(string $application) => \dev\SentinelLib::isRemovedByExport($application.'/') === FALSE));

		$this->assertEquals([], $missing, 'application dont des routes d\'écriture n\'ont aucun banc et aucune raison dans UNBENCHED : écrire le banc du paquet sur structure\AttackBenchFixture : '.implode(', ', $missing));
		$this->assertEquals([], $stale, 'application déclarée dans UNBENCHED dont plus aucune route d\'écriture n\'est hors banc, retirer la déclaration : '.implode(', ', $stale));

	}

	public function testPlayed(): void {
		$this->assertEquals([], $this->unplayed, 'déclaré dans un banc sans qu\'aucune de ses méthodes publiques test* le rejoue : appeler attackModule() sur le module, attackPosts() pour POSTS, getGetRoutes(), getCreateRoutes(), getTokenRoutes(), getAddressRoutes(), getGuestRoutes() et getTeamPages(), depuis une méthode test* : '.implode(' · ', $this->unplayed));
	}

	/**
	 * Le détecteur des rejeux, sur un banc en ligne : un module cité par son alias, par son nom complet, par le
	 * namespace du fichier, et un appel hors d'une méthode publique `test*`, qui ne compte pas.
	 */
	public function testPlayedDetector(): void {

		$code = <<<'PHP'
<?php
namespace bench;

use other\Operation as Entry;

class AttackBenchTest {

	public function testEntry(): void {
		$this->attackModule(Entry::class);
	}

	public function testRegister(): void {
		$this->attackModule(Register::class);
		$this->attackModule(\third\Cashflow::class);
	}

	private function testHidden(): void {
		$this->attackModule(Hidden::class);
		$this->attackPosts();
	}

	public function attackAll(): void {
		$this->attackModule(Other::class);
	}

}
PHP;

		$played = self::getPlayed(\dev\SentinelLib::getTokens($code));

		$this->assertEquals(['other\operation', 'bench\register', 'third\cashflow'], $played['modules'], 'les modules rejoués depuis une méthode publique test*, use et namespace résolus');
		$this->assertFalse($played['posts'], 'attackPosts() dans une méthode privée ne rejoue pas POSTS');

	}

	/**
	 * Les bancs du dépôt, par leur classe. Chacun se lit par réflexion : sa classe se charge par l'autoload des tests,
	 * sans être instanciée.
	 *
	 * @return array<string, \ReflectionClass>
	 */
	private static function getBenches(): array {

		$benches = [];

		foreach(\dev\SentinelLib::getFiles('AttackBench.t.php') as $file => $path) {

			$class = \Package::getPackageFromPath($path).'\AttackBenchTest';

			$benches[$class] = new \ReflectionClass($class);

		}

		return $benches;

	}

	/**
	 * Une déclaration par fichier de pages, sans ceux dont la copie publiée retire le banc : leurs routes y sont lues sans
	 * banc (`init()`), et leur compte ne se juge que dans le dépôt de l'équipe, où le banc les lit.
	 */
	private static function getDeclared(array $declared): array {
		return array_filter($declared, fn(string $file) => self::isBenchRemovedByExport($file) === FALSE, ARRAY_FILTER_USE_KEY);
	}

	/**
	 * Le banc du paquet de `$file` est un fichier que l'export retire (`accounting/company/test/AttackBench.t.php`, privé
	 * dans `MainSetting::EXPORT_PRIVATE_PATHS`). Le banc d'un paquet est son `test/AttackBench.t.php` (`getBenches()`),
	 * et ses `PAGES` sont des dossiers de pages de ce paquet (`AttackBenchFixture`) : une page se rattache au banc de son
	 * paquet, dont la copie ne garde plus de `PAGES` à lire.
	 */
	private static function isBenchRemovedByExport(string $file): bool {
		return \dev\SentinelLib::isRemovedByExport(implode('/', array_slice(explode('/', $file), 0, 2)).'/test/AttackBench.t.php');
	}

	/** La classe du banc qui juge les pages de `$file`, ou NULL. */
	private static function getBench(array $benches, string $file): ?string {

		foreach($benches as $class => $bench) {

			foreach($bench->getConstant('PAGES') as $directory) {

				if(str_starts_with($file, $directory.'/')) {
					return $class;
				}

			}

		}

		return NULL;

	}

	/**
	 * Ce que les méthodes publiques `test*` d'un banc rejouent : les modules passés à `attackModule()`, en nom complet
	 * et en minuscules, et si l'une appelle `attackPosts()`.
	 *
	 * @return array{modules: string[], posts: bool}
	 */
	private static function getPlayed(array $tokens): array {

		$namespace = strtolower(\dev\SentinelLib::getNamespace($tokens));
		$uses = self::getUses($tokens);

		$modules = [];
		$posts = FALSE;

		foreach($tokens as $i => [$type]) {

			if(
				$type !== T_FUNCTION or
				$tokens[$i + 1][0] !== T_STRING or
				str_starts_with($tokens[$i + 1][1], 'test') === FALSE or
				self::isPublic($tokens, $i) === FALSE
			) {
				continue;
			}

			$open = $i;

			while($tokens[$open][0] !== '{') {
				$open++;
			}

			$close = \dev\SentinelLib::getClosing($tokens, $open);

			for($j = $open; $j < $close; $j++) {

				if(
					$tokens[$j][0] !== T_STRING or
					$tokens[$j - 1][0] !== T_OBJECT_OPERATOR or
					$tokens[$j + 1][0] !== '('
				) {
					continue;
				}

				if($tokens[$j][1] === 'attackPosts') {
					$posts = TRUE;
				} else if(
					$tokens[$j][1] === 'attackModule' and
					in_array($tokens[$j + 2][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE) and
					$tokens[$j + 3][0] === T_DOUBLE_COLON and
					$tokens[$j + 4][0] === T_CLASS
				) {
					$modules[] = self::resolve($tokens[$j + 2], $namespace, $uses);
				}

			}

		}

		return ['modules' => $modules, 'posts' => $posts];

	}

	/** La méthode déclarée en `$position` est publique : `public`, ou sans visibilité écrite. */
	private static function isPublic(array $tokens, int $position): bool {

		for($i = $position - 1; $i >= 0 and in_array($tokens[$i][0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT], TRUE); $i--) {

			if($tokens[$i][0] === T_PROTECTED or $tokens[$i][0] === T_PRIVATE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Les imports de classe du fichier, par alias en minuscules, posés hors de toute accolade : un `use` dans une
	 * classe importe un trait.
	 *
	 * @return array<string, string>
	 */
	private static function getUses(array $tokens): array {

		$uses = [];
		$depth = 0;

		foreach($tokens as $i => [$type]) {

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {
				$depth++;
			} else if($type === '}') {
				$depth--;
			} else if($type === T_USE and $depth === 0 and in_array($tokens[$i + 1][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE)) {

				$name = ltrim($tokens[$i + 1][1], '\\');
				$alias = ($tokens[$i + 2][0] === T_AS) ? $tokens[$i + 3][1] : substr(strrchr('\\'.$name, '\\'), 1);

				$uses[strtolower($alias)] = strtolower($name);

			}

		}

		return $uses;

	}

	/** Le nom complet, en minuscules, d'un nom de classe écrit dans le fichier, comme PHP le résout. */
	private static function resolve(array $token, string $namespace, array $uses): string {

		[$type, $text] = $token;

		if($type === T_NAME_FULLY_QUALIFIED) {
			return strtolower(ltrim($text, '\\'));
		}

		$name = strtolower($text);
		$first = strtok($name, '\\');

		if(isset($uses[$first])) {
			return $uses[$first].substr($name, strlen($first));
		}

		return ($namespace === '') ? $name : $namespace.'\\'.$name;

	}

}
?>
