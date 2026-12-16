<?php
namespace structure;

class MemoizationSentinelTest extends \dev\SentinelTest {

	const MEMOIZED = [
		'accounting/account/Account.s.php:summaryAccountingBalanceCategories' => ['global', 'réglage posé au chargement du package'],
		'accounting/account/lib/Account.l.php:cAccountByKey' => ['structure', 'clé par structure, exercice et jour (getKey())'],
		'accounting/account/lib/Account.l.php:usedByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'accounting/asset/lib/Depreciation.l.php:cDepreciationByFinancialYear' => ['structure', 'clé par structure connectée et exercice (getCacheKey())'],
		'accounting/asset/lib/Expense.l.php:hasAssetsByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'accounting/bank/lib/Aggregator.l.php:aggregator' => ['global', 'service bancaire déclaré par un package, le même pour toute l\'installation'],
		'accounting/bank/lib/Reader.l.php:reader' => ['global', 'lecture des relevés bancaires PDF déclarée par un package, la même pour toute l\'installation'],
		'accounting/bank/lib/Method.l.php:patterns' => ['global', 'motifs compilés depuis une constante'],
		'accounting/bank/lib/Method.l.php:transliterator' => ['global', 'translittérateur ICU, sans donnée'],
		'accounting/cash/lib/Partner.l.php:partners' => ['global', 'prestataires des cahiers de caisse déclarés par des packages, les mêmes pour toute l\'installation'],
		'accounting/company/lib/Reader.l.php:reader' => ['global', 'classement des articles du dictionnaire déclaré par un package, le même pour toute l\'installation'],
		'accounting/cash/lib/RegisterMethod.l.php:methodsByStructure' => ['structure', 'indexé par l\'id de la structure, vidé à chaque écriture du Lib'],
		'accounting/loan/lib/Reader.l.php:reader' => ['global', 'lecture des documents d\'emprunt déclarée par un package, la même pour toute l\'installation'],
		'accounting/proof/lib/Reader.l.php:reader' => ['global', 'lecture des justificatifs déclarée par un package, la même pour toute l\'installation'],
		'community/forum/Forum.s.php:open' => ['global', 'closure de l\'ouverture de la communauté, posée au chargement du package et reposée par un test'],
		'community/forum/Forum.s.php:discussion' => ['global', 'closure de l\'ouverture de la Discussion, posée au chargement du package et reposée par un test'],
		'community/forum/Forum.s.php:visitor' => ['global', 'lecture de la communauté fermée par le visiteur sans compte, posée au chargement du package selon l\'environnement et reposée par un test'],
		'community/forum/lib/Badge.l.php:cBadge' => ['global', 'badges de la communauté écrits par l\'équipe, les mêmes pour tout le parc, vidés à chaque écriture'],
		'community/forum/lib/Badge.l.php:points' => ['user', 'indexé par l\'id du compte'],
		'community/forum/lib/GroupMember.l.php:cGroupMember' => ['global', 'groupes des membres de la communauté, lus dans la base commune, les mêmes pour tout le parc, vidés à chaque écriture d\'un groupe ou d\'une appartenance'],
		'community/forum/lib/Space.l.php:missing' => ['user', 'indexé par l\'id du salon, puis par celui du compte'],
		'community/forum/lib/Space.l.php:held' => ['user', 'indexé par l\'offre, puis par l\'id du compte, lu par les pages seules'],
		'community/forum/lib/Space.l.php:cSpaceActive' => ['global', 'espaces ouverts et leurs salons, les mêmes pour tout le parc, lus par les pages seules et vidés à chaque écriture d\'un espace ou d\'un salon'],
		'community/forum/Forum.s.php:admins' => ['global', 'administrateurs de la communauté, posés au chargement du package depuis une constante et reposés par un test'],
		'community/forum/module/Profile.e.php:transliterator' => ['global', 'translittérateur construit depuis une règle constante, le même pour toute l\'installation'],
		'community/build/lib/ForumOwner.l.php:contributionAuthors' => ['global', 'auteur de la contribution que présente un sujet, indexé par l\'id du sujet, lu dans la base commune, le même pour tout compte'],
		'community/moderation/lib/Moderator.l.php:ids' => ['global', 'modérateurs de la communauté, lus dans la base commune, vidés à chaque nomination et retrait'],
		'community/moderation/lib/Sanction.l.php:suspended' => ['user', 'indexé par l\'id de l\'utilisateur'],
		'community/project/Project.s.php:open' => ['global', 'closure de l\'ouverture des projets, posée au chargement du package et reposée par un test'],
		'community/project/Project.s.php:menu' => ['global', 'closure des chemins de la communauté vers les projets, posée au chargement du package et reposée par un test'],
		'community/exploration/Exploration.s.php:open' => ['global', 'closure de l\'ouverture de l\'Exploration, posée au chargement du package et reposée par un test'],
		'connector/stripe/lib/CashPartner.l.php:ledgers' => ['structure', 'indexé par l\'id de la structure puis par la date de départ, parcours brut du grand livre sans solde calculé, vidé par clearCache()'],
		'accounting/company/lib/Company.l.php:captureIds' => ['global', 'structures des captures lues dans la base commune, en dev seulement, sans dépendre de la structure connectée'],
		'accounting/company/lib/Teletransmission.l.php:hasTableByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'accounting/company/lib/Teletransmission.l.php:teletransmission' => ['global', 'répondant de la télétransmission déclaré par un package, le même pour toute l\'installation'],
		'accounting/financialYear/lib/FinancialYear.l.php:cAllByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'accounting/financialYear/lib/FinancialYear.l.php:cOpenFinancialYearByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'accounting/financialYear/lib/FinancialYear.l.php:eLastByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'accounting/help/lib/LanguageModel.l.php:relay' => ['global', 'lecture déclarée par un package, la même pour toute l\'installation'],
		'accounting/invoicing/lib/Platform.l.php:platform' => ['global', 'plateforme agréée déclarée par un package, la même pour toute l\'installation'],
		'accounting/journal/lib/JournalCode.l.php:cJournalCodeByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'connector/lawWatch/lib/Legifrance.l.php:token' => ['global', 'jeton d\'accès à l\'API Légifrance, commun à tout le parc'],
		'connector/edi/lib/Sftp.l.php:share' => ['global', 'partage de connexion du processus vers PassTrans, sans donnée de structure'],
		'connector/enableBanking/EnableBanking.s.php:cutOff' => ['global', 'coupure de l\'instance posée hors d\'une instance coupée, par un test, qui ne fait que fermer, sans donnée de structure'],
		'connector/enableBanking/lib/EnableBanking.l.php:networkErrors' => ['global', 'compte d\'erreurs réseau du processus, sans donnée de structure'],
		'connector/reading/lib/LanguageModel.l.php:models' => ['global', 'modèles déclarés par les connecteurs, les mêmes pour toute l\'installation'],
		'connector/pdp/Pdp.s.php:cutOff' => ['global', 'coupure de l\'instance posée hors d\'une instance coupée, par un test, qui ne fait que fermer, sans donnée de structure'],
		'connector/pdp/lib/Curl.l.php:pause' => ['global', 'durée de la pause, armée le temps de withPause() et remise à zéro à sa sortie, sans donnée de structure'],
		'connector/pdp/lib/Curl.l.php:requester' => ['global', 'closure posée par un test pour répondre à la place de SUPER PDP, sans donnée'],
		'connector/pdp/lib/Curl.l.php:waiter' => ['global', 'closure posée par un test pour recevoir les attentes, sans donnée'],
		'connector/pdp/lib/Superpdp.l.php:failDepth' => ['global', 'profondeur d\'appels imbriqués du processus'],
		'commercialisation/external/lib/Reader.l.php:reader' => ['global', 'lecture des documents de vente déclarée par un package, la même pour toute l\'installation'],
		'commercialisation/pass/lib/Pass.l.php:failDepth' => ['global', 'profondeur d\'appels imbriqués du processus'],
		'commercialisation/pass/lib/Pass.l.php:cSaleForAccountByStructure' => ['structure', 'indexé par l\'id de la structure connectée, puis par vente, vidé par clearCache() à chaque écriture d\'un compte de produit'],
		'connector/pdp/lib/SuperpdpBuilder.l.php:unknownStatusCodes' => ['global', 'codes de statut déjà signalés, communs à toutes les structures'],
		'connector/pdp/lib/SuperpdpConnection.l.php:cachedConnectedPartnerByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'connector/pdp/lib/SuperpdpConnection.l.php:cachedValidPartnerByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'accounting/preaccounting/lib/Fec.l.php:advanceByStructure' => ['structure', 'indexé par l\'id de la structure, puis par empreinte de règlement'],
		'accounting/preaccounting/lib/Fec.l.php:ccAccrualBySaleByStructure' => ['structure', 'indexé par l\'id de la structure, puis par vente'],
		'accounting/preaccounting/lib/Item.l.php:cItemPassByStructure' => ['structure', 'indexé par l\'id de la structure, puis par période de livraison, vidé par clearCache() à chaque écriture d\'un compte d\'article ou de produit'],
		'accounting/proof/lib/Suggestion.l.php:wordsByStructure' => ['structure', 'indexé par l\'id de la structure connectée'],
		'base/dashboard/Dashboard.s.php:enabled' => ['global', 'réglage posé au chargement du package'],
		'base/dashboard/Dashboard.s.php:resolve' => ['global', 'réglage posé au chargement du package'],
		'base/dashboard/Dashboard.s.php:team' => ['global', 'réglage posé au chargement du package'],
		'base/dashboard/lib/Dashboard.l.php:blocks' => ['global', 'déclaration des blocs lue dans les packages'],
		'base/dashboard/lib/Dashboard.l.php:contributions' => ['global', 'déclaration des contributions lue dans les packages'],
		'base/entry/lib/Entry.l.php:read' => ['global', 'numéro de la lecture en cours, un compteur qui ne porte aucune donnée'],
		'base/entry/lib/HarvestIntention.l.php:plantsKnown' => ['structure', 'clé par lecture et structure, une seule clé gardée'],
		'base/entry/lib/TimeIntention.l.php:objects' => ['structure', 'clé par lecture, structure et jour dit, une seule clé gardée'],
		'base/mail/Mail.s.php:emailName' => ['global', 'réglage posé au chargement de l\'application'],
		'base/mail/lib/CustomizeType.l.php:types' => ['global', 'types d\'e-mails déclarés par les packages'],
		'base/mail/lib/Provider.l.php:providers' => ['global', 'fournisseurs d\'envoi déclarés par les packages'],
		'commercialisation/selling/Selling.s.php:marketDeviceActive' => ['global', 'coupure de la caisse de l\'appareil, la même pour tout le parc, que seuls les tests changent'],
		'main/main/Main.s.php:emailName' => ['global', 'réglage posé au chargement de l\'application'],
		'main/main/Main.s.php:cutOff' => ['global', 'verrou de l\'installation, posé par son secret.c.php, sans donnée de structure'],
		'main/main/Main.s.php:hasYesterdayLoginKey' => ['global', 'la clé du formulaire d\'entrée sur hier est-elle posée, réglage de l\'installation lu au chargement du secret'],
		'internal/yesterday/Yesterday.s.php:hasLoginKey' => ['global', 'la clé du formulaire d\'entrée sur hier est-elle posée, réglage de l\'installation lu au chargement du secret'],
		'main/main/Main.s.php:forumOpen' => ['global', 'closure de l\'ouverture de la communauté, posée au chargement de l\'application et reposée par un test, lue pour le compte passé'],
		'main/main/lib/Pdf.l.php:cutOff' => ['global', 'marque des PDF posée hors d\'une instance coupée, par un test ou un échantillon, sans donnée de structure'],
		'main/main/lib/Pdf.l.php:blank' => ['global', 'page blanche rendue à la place du PDF, posée par le lanceur de tests seul, sans donnée de structure'],
		'main/main/lib/Mail.l.php:sent' => ['global', 'journal des envois du processus, tenu en dev seulement pour les tests'],
		'base/media/Media.s.php:mediaDriver' => ['global', 'réglage posé au chargement de l\'application'],
		'base/media/Media.s.php:images' => ['global', 'complété au chargement du package par les types que déclarent les autres packages, les mêmes pour toute l\'installation'],
		'base/media/Media.s.php:types' => ['global', 'réglage posé au chargement du package'],
		'base/media/lib/Media.l.php:hashesPending' => ['global', 'empreintes de fichiers en attente par type, uniques sur tout le stockage, vidées par deleteFilesPending()'],
		'base/notification/Notification.s.php:enabled' => ['global', 'réglage posé au chargement du package'],
		'base/notification/Notification.s.php:pilotage' => ['global', 'closure de la porte de l\'offre Pilotage, posée au chargement du package et reposée par un test'],
		'base/notification/Notification.s.php:resolve' => ['global', 'réglage posé au chargement du package'],
		'base/notification/lib/Notification.l.php:databaseByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'base/notification/lib/Notification.l.php:sources' => ['global', 'packages qui déclarent des notifications'],
		'base/portability/Portability.s.php:open' => ['global', 'réglage posé au chargement du package, une closure qu\'un test remplace pour éprouver le côté fermé'],
		'base/scene/lib/Upload.l.php:node' => ['global', 'chemin réel du binaire node du serveur, le même pour tout le parc'],
		'base/scene/lib/Upload.l.php:rules' => ['global', 'règles d\'un profil de téléversement lues d\'un fichier du dépôt, les mêmes pour tout le parc'],
		'base/sandbox/lib/Copy.l.php:bodyMaxSent' => ['global', 'borne de remplacement de l\'envoi posée par un test, sans donnée de structure'],
		'base/sandbox/lib/Channel.l.php:transport' => ['global', 'transport de remplacement posé par un test, sans donnée de structure'],
		'base/sandbox/lib/Channel.l.php:name' => ['global', 'nom des structures de test posé par un test, sans donnée de structure'],
		'base/sandbox/lib/Demo.l.php:demoMs' => ['global', 'modules de la base de démonstration'],
		'base/sandbox/lib/Demo.l.php:ms' => ['global', 'modules du schéma, sans donnée'],
		'base/sandbox/lib/Demo.l.php:packages' => ['global', 'packages de la base'],
		'base/sandbox/Sandbox.s.php:hasCreateKey' => ['global', 'la clé du canal du bac à sable est-elle posée, réglage de l\'installation lu au chargement du secret'],
		'base/sandbox/Sandbox.s.php:hasLoginKey' => ['global', 'la clé des liens d\'entrée du bac à sable est-elle posée, réglage de l\'installation lu au chargement du secret'],
		'base/sandbox/Sandbox.s.php:hasCopyKey' => ['global', 'la clé des copies de structures de formation est-elle posée, réglage de l\'installation lu au chargement du secret'],
		'base/sandbox/Sandbox.s.php:hasDemoWatchKey' => ['global', 'la clé de la veille de la démo est-elle posée, réglage de l\'installation lu au chargement du secret'],
		'base/structure/Structure.s.php:fixtureForum' => ['global', 'réglage posé au chargement du package, une closure qu\'un test remplace pour éprouver le côté fermé'],
		'base/structure/Structure.s.php:hasDemoWatchKey' => ['global', 'l\'adaptateur de la clé de la veille de la démo, réglage de l\'installation lu au chargement du secret'],
		'base/structure/lib/Affiliation.l.php:cCommunityByStructure' => ['structure', 'clé par structure et utilisateur'],
		'base/structure/lib/Conf.l.php:cachedByStructure' => ['structure', 'indexé par l\'id de la structure, une copie par Lib qui emploie le trait'],
		'base/structure/lib/Demo.l.php:names' => ['global', 'prénoms tirés d\'une constante'],
		'base/structure/lib/Profile.l.php:followedByUser' => ['user', 'indexé par l\'id du compte, jamais rempli sous une borne de la requête, vidé par clearCache() à chaque suivi posé ou retiré'],
		'base/structure/lib/Fixture.l.php:writes' => ['global', 'compte d\'écritures du script de décor'],
		'base/structure/lib/Member.l.php:cMemberOnline' => ['user', 'indexé par l\'id de l\'utilisateur'],
		'base/structure/lib/Member.l.php:eMemberVisitor' => ['user', 'indexé par l\'id de l\'utilisateur, puis par celui de la structure'],
		'base/structure/lib/Member.l.php:viewsCached' => ['structure', 'indexé par la clé redis, qui porte l\'id de la structure et celui de l\'utilisateur'],
		'base/structure/lib/Structure.l.php:companyApiLast' => ['global', 'heure du dernier envoi à l\'annuaire des entreprises du processus, qui ne fait qu\'allonger une pause, sans donnée de structure'],
		'base/structure/lib/Structure.l.php:vatZoneChanges' => ['structure', 'indexé par l\'id de la structure, vidé au dépôt du message après le commit'],
		'base/structure/lib/Weather.l.php:fetcher' => ['global', 'fonction de lecture substituée par les tests'],
		'base/structure/module/Structure.e.php:cProduction' => ['structure', 'indexé par l\'id de la structure'],
		'base/structure/module/Structure.e.php:eCommunity' => ['structure', 'indexé par l\'id de la structure'],
		'base/structure/module/Structure.e.php:eStructureConnected' => ['structure', 'la structure connectée elle-même, posée et retirée par setConnected()'],
		'base/structure/module/Structure.e.php:eSystem' => ['structure', 'indexé par l\'id de la structure'],
		'base/structure/module/Structure.e.php:producerType' => ['structure', 'indexé par l\'id de la structure'],
		'base/structure/module/Structure.e.php:seasonPlanned' => ['structure', 'indexé par l\'id de la structure'],
		'base/structure/module/Structure.e.php:sharedWithCommunity' => ['structure', 'clé par structure, utilisateur, droit et borne de la requête'],
		'base/user/User.s.php:avatarUpload' => ['global', 'closure du drapeau FEATURE_UPLOAD_MODEL, posée au chargement du package et reposée par un test'],
		'base/user/User.s.php:inraeEnabled' => ['global', 'closure du drapeau des écrans du partenariat INRAE, posée au chargement du package et reposée par un test'],
		'base/user/lib/AdminLog.l.php:recorded' => ['global', 'une requête ne s\'inscrit qu\'une fois au journal'],
		'base/structure/lib/Role.l.php:restrictedByRole' => ['user', 'copies d\'un rôle bornées aux scopes d\'un jeton, indexées par l\'objet du rôle source et par les scopes, sans autre donnée que ce rôle'],
		'base/user/lib/Connection.l.php:eUserOnline' => ['user', 'l\'utilisateur connecté, unique dans une requête'],
		'base/user/lib/Connection.l.php:onlineByToken' => ['user', 'posé avec l\'utilisateur connecté, par le même setOnline()'],
		'base/user/lib/Connection.l.php:restrictedScopes' => ['user', 'la borne d\'un appel de l\'API, posée par connect() pour la structure et les scopes du jeton, qui ne fait que resserrer : un processus qui joue plusieurs appels (une tâche planifiée par Api::read(), un test) garde la dernière jusqu\'au suivant, qui la remplace'],
		'base/user/lib/Connection.l.php:restrictedStructures' => ['user', 'la borne d\'un appel de l\'API, posée par connect() pour la structure et les scopes du jeton, qui ne fait que resserrer : un processus qui joue plusieurs appels (une tâche planifiée par Api::read(), un test) garde la dernière jusqu\'au suivant, qui la remplace'],
		'base/user/lib/Country.l.php:countries' => ['global', 'liste des pays'],
		'base/user/lib/Sms.l.php:sender' => ['global', 'expéditeur des SMS, posé au chargement par le secret de l\'environnement, sans donnée de structure'],
		'base/user/lib/Tab.l.php:eUserWorkstation' => ['global', 'compte du poste, déclaré par son secret, le même pour toute structure'],
		'base/user/lib/UserAvatar.l.php:catalog' => ['global', 'catalogue de l\'éditeur d\'avatar lu d\'un fichier, le même pour tout le parc'],
		'base/user/lib/UserAvatar.l.php:eUserAvatarByUser' => ['user', 'indexé par l\'id de l\'utilisateur, oublié à chaque écriture du Lib, jamais gardé dans une transaction'],
		'commercialisation/amap/Amap.s.php:enabled' => ['global', 'closure du drapeau de l\'AMAP, posée au chargement du package et reposée par un test'],
		'commercialisation/amap/Amap.s.php:enabledByUser' => ['user', 'indexé par l\'id de l\'utilisateur, vidé quand la closure est reposée'],
		'commercialisation/amap/lib/Producer.l.php:activeByStructure' => ['structure', 'indexé par l\'id de la structure qui livre'],
		'commercialisation/amap/lib/Producer.l.php:cProducerByProducer' => ['structure', 'indexé par l\'id de la structure'],
		'commercialisation/amap/lib/Referent.l.php:producerIdsByAmapAndUser' => ['structure', 'clé par structure et utilisateur'],
		'commercialisation/local/Local.s.php:host' => ['global', 'hôte de la requête, posé au chargement du package et reposé par un test (HostSentinel)'],
		'commercialisation/local/Local.s.php:names' => ['structure', 'indexé par l\'id de la structure de chaque boutique affichée, posé avec shops par setNameAndShops()'],
		'commercialisation/local/Local.s.php:open' => ['global', 'ouverture de l\'hôte selon l\'environnement, posée au chargement du package et reposée par un test (HostSentinel)'],
		'commercialisation/local/Local.s.php:shops' => ['structure', 'indexé par l\'id de la structure de chaque boutique affichée, posé avec names par setNameAndShops()'],
		'commercialisation/pass/lib/PassCard.l.php:passCard' => ['global', 'prestataire de la carte des abonnements déclaré par un package, le même pour toute l\'installation'],
		'commercialisation/payment/lib/ConnectedAccount.l.php:connectedAccount' => ['global', 'compte connecté déclaré par un package, le même pour toute l\'installation'],
		'commercialisation/payment/lib/OnlineRefund.l.php:onlineRefund' => ['global', 'remboursement en ligne déclaré par un package, le même pour toute l\'installation'],
		'commercialisation/payment/lib/Method.l.php:cMethodByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'commercialisation/payment/lib/Partner.l.php:partners' => ['global', 'prestataires d\'encaissement en ligne déclarés par des packages, les mêmes pour toute l\'installation'],
		'commercialisation/payment/lib/PaymentTransaction.l.php:recalculate' => ['global', 'interrupteur posé par l\'appelant le temps d\'un lot'],
		'connector/stripe/lib/Stripe.l.php:cache' => ['structure', 'indexé par l\'id de la structure'],
		'connector/stripe/lib/Stripe.l.php:chargesRead' => ['structure', 'indexé par l\'id de la connexion Stripe, une par structure, vidé par clearCache()'],
		'connector/stripe/lib/Stripe.l.php:requester' => ['global', 'closure posée par un test pour répondre à la place de Stripe, sans donnée'],
		'connector/sumup/lib/Account.l.php:transport' => ['global', 'closure posée par un test pour tenir la place du réseau vers SumUp, sans donnée'],
		'connector/sumup/lib/Checkout.l.php:requester' => ['global', 'closure posée par un test pour répondre à la place de SumUp, sans donnée'],
		'connector/sumup/lib/Sumup.l.php:accounts' => ['structure', 'indexé par l\'id de la structure, vidé à chaque écriture du compte et par clearCache()'],
		'connector/sumup/lib/Reader.l.php:requester' => ['global', 'closure posée par un test pour répondre à la place de SumUp, sans donnée'],
		'connector/sumup/lib/Sheet.l.php:transport' => ['global', 'closure posée par un test pour tenir la place du réseau vers Google, sans donnée'],
		'connector/sumup/lib/Transaction.l.php:reader' => ['global', 'closure posée par un test pour répondre à la place de l\'historique SumUp, sans donnée'],
		'connector/sumup/lib/Transaction.l.php:transactionsByDay' => ['structure', 'indexé par l\'id de la structure puis par jour, vidé par setReader()'],
		'connector/zoom/lib/Zoom.l.php:transport' => ['global', 'closure posée par un test pour tenir la place du réseau vers Zoom, sans donnée'],
		'commercialisation/payment/lib/Terminal.l.php:terminal' => ['global', 'prestataire du TPE déclaré par un package, le même pour toute l\'installation'],
		'commercialisation/quotation/lib/Quotation.l.php:index' => ['global', 'index du référentiel de base, commun à tout le parc'],
		'commercialisation/quotation/lib/Reference.l.php:cCommunityByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'commercialisation/quotation/lib/Reference.l.php:cStructure' => ['structure', 'indexé par l\'id de la structure, tout le parc lu d\'un coup'],
		'commercialisation/selling/lib/Dashboard.l.php:selling' => ['structure', 'indexé par l\'id de la structure'],
		'commercialisation/shop/Shop.s.php:domain' => ['global', 'réglage posé au chargement du package'],
		'commercialisation/shop/Shop.s.php:sharedCard' => ['global', 'réglage posé au chargement du package, remplacé par un test le temps d\'une méthode'],
		'commercialisation/shop/lib/Range.l.php:cCatalogOnline' => ['user', 'catalogues des structures de l\'utilisateur connecté, unique dans une requête'],
		'commercialisation/shop/lib/Share.l.php:cacheList' => ['global', 'indexé par l\'id de la boutique, unique dans la base commune'],
		'commercialisation/shop/lib/Share.l.php:cacheMatch' => ['structure', 'indexé par boutique puis par structure'],
		'commercialisation/shop/lib/SharedCard.l.php:sharedCard' => ['global', 'prestataire de la carte des boutiques collectives déclaré par un package, le même pour toute l\'installation'],
		'commercialisation/shop/lib/Shop.l.php:featureCache' => ['structure', 'indexé par l\'id de la structure qui porte la boutique, puis par boutique et par fonction, oublié par clearFeatureCache(), que ShareLib::clearCache() appelle'],
		'commercialisation/shop/lib/Shop.l.php:sharedCache' => ['structure', 'indexé par l\'id de la structure porteuse, puis par offre, oublié par clearFeatureCache()'],
		'connector/brevo/Brevo.s.php:apiKey' => ['global', 'réglage posé au chargement de l\'application'],
		'connector/brevo/Brevo.s.php:webhookToken' => ['global', 'réglage posé au chargement de l\'application'],
		'connector/mailjet/Mailjet.s.php:apiKeyPrivate' => ['global', 'réglage posé au chargement de l\'application'],
		'connector/mailjet/Mailjet.s.php:apiKeyPublic' => ['global', 'réglage posé au chargement de l\'application'],
		'connector/mailjet/Mailjet.s.php:apiToken' => ['global', 'réglage posé au chargement de l\'application'],
		'internal/aggregate/lib/CultivationProjection.l.php:monthByWeek' => ['global', 'calendrier, sans donnée'],
		'internal/communication/lib/TeamChannel.l.php:sender' => ['global', 'porteur des salons de l\'équipe, posé au chargement par le secret de l\'environnement, sans donnée de structure'],
		'internal/data/lib/Migrate.l.php:running' => ['structure', 'doNN en cours, indexés par l\'id de la structure migrée, que la fonction d\'arrêt rend à leur version'],
		'internal/data/lib/Schema.l.php:tables' => ['global', 'tables de chaque base, lues le temps d\'un SchemaLib::read() et vidées à sa sortie, sans donnée de structure'],
		'internal/data/lib/Schema.l.php:columns' => ['global', 'colonnes de chaque table, lues le temps d\'un SchemaLib::read() et vidées à sa sortie, sans donnée de structure'],
		'internal/data/lib/Schema.l.php:indexes' => ['global', 'index de chaque table, lus le temps d\'un SchemaLib::read() et vidés à sa sortie, sans donnée de structure'],
		'internal/data/lib/Schema.l.php:lowerCaseTableNames' => ['global', 'réglage lower_case_table_names du serveur, lu le temps d\'un SchemaLib::read() et vidé à sa sortie'],
		'internal/migration/lib/History.l.php:tables' => ['global', 'présence de la table des migrations jouées, par base, lue une fois par processus, sans donnée de structure'],
		'internal/mycelium/Mycelium.s.php:orderKeys' => ['global', 'noms des clés de l\'ordre posées au chargement de l\'application, sans donnée de structure'],
		'internal/mycelium/lib/Deploy.l.php:cutOff' => ['global', 'coupure de l\'instance posée hors d\'une instance coupée, par un test, qui ne fait que fermer, sans donnée de structure'],
		'internal/mycelium/lib/Order.l.php:children' => ['global', 'processus enfants de la passe des ordres, à relever, sans donnée de structure'],
		'internal/mycelium/lib/Order.l.php:fingerprint' => ['global', 'empreinte des sources de la passe des ordres à son départ'],
		'internal/mycelium/lib/Order.l.php:pass' => ['global', 'descripteur du verrou ordres/passe, tenu pour la vie du processus de la passe'],
		'internal/mycelium/lib/Order.l.php:treeAt' => ['global', 'heure du dernier relevé de l\'arbre du clone par la passe des ordres, propre à son processus, sans donnée de structure'],
		'internal/mycelium/lib/Order.l.php:restarting' => ['global', 'la passe des ordres tenait-elle le verrou quand son code a changé, état propre à son processus et perdu à sa relance, sans donnée de structure'],
		'internal/mycelium/lib/Order.l.php:unsettled' => ['global', 'chemins des dossiers de déroulé que la passe des ordres ne retente plus, liste propre à son processus et vidée à sa relance, sans donnée de structure'],
		'main/admin/lib/Statistic.l.php:activeByDay' => ['global', 'statistique du parc, clé par période'],
		'main/admin/lib/Statistic.l.php:activeByRange' => ['global', 'statistique du parc, clé par période'],
		'main/admin/lib/Statistic.l.php:invoicesByDay' => ['global', 'statistique du parc, clé par période'],
		'main/admin/lib/Statistic.l.php:paymentsByDay' => ['global', 'statistique du parc, clé par période'],
		'main/admin/lib/Statistic.l.php:productionByDay' => ['global', 'statistique du parc, clé par période'],
		'main/admin/lib/Statistic.l.php:productionFirstDays' => ['global', 'statistique du parc, toutes structures'],
		'main/admin/lib/Statistic.l.php:rolesByDay' => ['global', 'statistique du parc, clé par période'],
		'main/admin/lib/Statistic.l.php:salesByDay' => ['global', 'statistique du parc, clé par période'],
		'main/admin/lib/StatisticAccountingTraversal.l.php:accountants' => ['global', 'statistiques du parc, remises à zéro à chaque calcul'],
		'main/admin/lib/StatisticAccountingTraversal.l.php:annotationLast' => ['structure', 'indexé par l\'id de la structure, remis à zéro à chaque calcul'],
		'main/admin/lib/StatisticAccountingTraversal.l.php:groups' => ['global', 'agrégat du parc, remis à zéro à chaque calcul'],
		'main/admin/lib/StatisticAccountingTraversal.l.php:money' => ['structure', 'indexé par l\'id de la structure, remis à zéro à chaque calcul'],
		'main/admin/lib/StatisticAccountingTraversal.l.php:started' => ['structure', 'indexé par l\'id de la structure, remis à zéro à chaque calcul'],
		'main/learning/lib/Share.l.php:cShareByUser' => ['user', 'indexé par l\'id de l\'utilisateur'],
		'main/learning/lib/Share.l.php:cCourseNetworkByUser' => ['user', 'indexé par l\'id de l\'utilisateur'],
		'main/main/lib/Place.l.php:fetcher' => ['global', 'fonction de lecture substituée par les tests'],
		'main/subscription/lib/Subscription.l.php:softwareCache' => ['structure', 'indexé par l\'id de la structure, puis par date'],
		'production/map/Map.s.php:irrigationEnabled' => ['global', 'réglage posé au chargement du package'],
		'production/map/Map.s.php:reliefTransport' => ['global', 'transport vers l\'IGN posé au chargement du package, qu\'un test remplace'],
		'production/map/Map.s.php:decorUploadEnabled' => ['global', 'réglage posé au chargement du package'],
		'production/map/Map.s.php:scenePublicEnabled' => ['global', 'closure du drapeau SCENE_PUBLIC, posée au chargement du package et reposée par un test'],
		'production/map/Map.s.php:mapboxToken' => ['global', 'réglage posé au chargement de l\'application'],
		'production/map/lib/DecorBuilding.l.php:choices' => ['global', 'choix de l\'éditeur lus dans un fichier du dépôt, les mêmes pour toutes les structures'],
		'crop/plant/lib/Community.l.php:placeByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'crop/plant/lib/PlantMapping.l.php:mapping' => ['global', 'table de correspondance lue dans un fichier du dépôt'],
		'crop/plant/lib/VarietyJournal.l.php:cPlantReference' => ['global', 'espèces du référentiel, indexées par leur fqn'],
		'production/work/Work.s.php:cActionMainByStructure' => ['structure', 'indexé par l\'id de la structure'],
		'production/toolbox/lib/Composition.l.php:sales' => ['structure', 'indexé par l\'id de la structure'],
		'production/toolbox/lib/Composition.l.php:source' => ['global', 'source du référentiel et de la mercuriale, commune à tout le parc'],
		'framework/core/Api.php:version' => ['global', 'version de l\'API de l\'appel en cours, reposée par ApiRoute::setVersion() à chaque appel'],
		'framework/core/Api.php:autoloadCallback' => ['global', 'chargeurs des ressources enregistrés au démarrage, vidés une fois les routes chargées'],
		'framework/core/Api.php:versionLoaded' => ['global', 'version sous laquelle le registre des routes s\'est chargé, une fois par processus'],
		'framework/core/Api.php:eLog' => ['global', 'journal de l\'appel en cours, posé une fois la clé reconnue et vidé à la fin de l\'appel'],
		'framework/core/Api.php:eAccessToken' => ['global', 'jeton de l\'appel en cours, posé avec le journal une fois la clé reconnue et vidé à toute sortie de l\'appel'],
		'framework/core/Api.php:routes' => ['global', 'registre des routes déclarées par les ressources, celui de la version chargée'],
		'framework/core/Api.php:elements' => ['global', 'registre des éléments exportés par les ressources, celui de la version chargée'],
		'framework/core/Api.php:elementOwners' => ['global', 'première instance de chaque ressource, par classe, la même pour toute l\'installation'],
		'framework/core/Api.php:fieldsPublished' => ['global', 'champs que la référence publie (dev\\ApiUi::getFields()), lus une fois par requête, dont les clés ne dépendent ni de la structure ni du compte'],
		'framework/core/Api.php:routesPublished' => ['global', 'routes que la référence publie (dev\\ApiUi::getRoutes()), lues une fois par requête, dont les clés ne dépendent ni de la structure ni du compte'],
	];

	/**
	 * Les fichiers de framework/ que la sentinelle lit quand même : `ModuleApi` y garde ce que la référence
	 * publie, que chaque création de l'API relit.
	 */
	const FRAMEWORK = ['framework/core/Api.php'];

	const KEYS = ['structure', 'user', 'global'];

	public function init() {

		// Les `.m.php` sont générés par `framework/dev/lib/Module.l.php` : `model` y est le singleton du
		// module, `affected` le compte de la dernière écriture, et `cache` est indexé par la clé que
		// pose l'appelant de `getCache()`.
		foreach(['.l.php', '.e.php', '.s.php'] as $suffix) {

			foreach(\dev\SentinelLib::getFiles($suffix) as $file => $path) {

				if(str_starts_with($file, 'framework/')) {
					continue;
				}

				foreach(self::findMemoizations(\dev\SentinelLib::getTokens(file_get_contents($path))) as $property => $line) {
					$this->addFoundKey('memoization', $file, $property, $line);
				}

			}

		}

		foreach(self::FRAMEWORK as $file) {

			foreach(self::findMemoizations(\dev\SentinelLib::getTokens(file_get_contents(\dev\SentinelLib::getRoot().'/'.$file))) as $property => $line) {
				$this->addFoundKey('memoization', $file, $property, $line);
			}

		}

	}

	public function testDeclared(): void {
		$this->assertDeclared('memoization', array_map(fn(array $declaration) => $declaration[1], self::MEMOIZED), 'propriété statique réaffectée et non déclarée dans MEMOIZED : la déclarer avec sa clé (structure, user ou global) et sa raison, et indexer par l\'id de la structure connectée une donnée qui en dépend');
	}

	public function testKeys(): void {

		$invalid = [];

		foreach(self::MEMOIZED as $memoization => [$key]) {

			if(in_array($key, self::KEYS, TRUE) === FALSE) {
				$invalid[] = $memoization;
			}

		}

		$this->assertEquals([], $invalid, 'déclaration sans clé connue ('.implode(', ', self::KEYS).') : '.implode(' · ', $invalid));

	}

	public function testDetector(): void {

		$code = <<<'PHP'
<?php
class Fixture {

	private static array $byStructure = [];
	protected static ?Fixture $current = NULL;
	public static $counter = 0;
	private static array $nested = [];
	const LIST = [];
	private static array $configuration = ['a' => 1];
	private $instance = [];

	public static function run(): void {

		static $local = NULL;
		$local = 1;

		self::$byStructure[1] = TRUE;
		static::$current ??= new Fixture();
		Fixture::$counter++;
		self::$nested[1][] = 2;
		$read = self::$configuration['a'];
		$this->instance = [];

	}

}
PHP;

		$this->assertEquals(
			['byStructure' => 4, 'current' => 5, 'counter' => 6, 'nested' => 7],
			self::findMemoizations(\dev\SentinelLib::getTokens($code))
		);

	}

	/**
	 * Les propriétés statiques déclarées dans une classe du fichier et réaffectées dans ce même
	 * fichier, avec la ligne de leur déclaration. Une statique jamais réaffectée est une constante
	 * de configuration, pas une mémoïsation.
	 *
	 * @return array<string, int>
	 */
	public static function findMemoizations(array $tokens): array {

		$declared = [];

		foreach($tokens as $i => [$type]) {

			if($type !== T_STATIC) {
				continue;
			}

			$previous = $tokens[$i - 1][0] ?? NULL;
			$next = $tokens[$i + 1][0] ?? NULL;

			if(
				in_array($previous, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY], TRUE) === FALSE and
				in_array($next, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY], TRUE) === FALSE
			) {
				continue;
			}

			for($j = $i + 1; isset($tokens[$j]); $j++) {

				$current = $tokens[$j][0];

				if($current === T_VARIABLE) {
					$declared[substr($tokens[$j][1], 1)] = $tokens[$j][2];
					break;
				}

				if(in_array($current, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE, '?', '|'], TRUE) === FALSE) {
					break;
				}

			}

		}

		$written = [];

		foreach($tokens as $i => [$type, $text]) {

			if(
				$type !== T_VARIABLE or
				($tokens[$i - 1][0] ?? NULL) !== T_DOUBLE_COLON or
				array_key_exists(substr($text, 1), $declared) === FALSE
			) {
				continue;
			}

			$after = $i + 1;

			while(($tokens[$after][0] ?? NULL) === '[') {
				$after = \dev\SentinelLib::getClosing($tokens, $after) + 1;
			}

			if(in_array($tokens[$after][0] ?? NULL, ['=', T_COALESCE_EQUAL, T_CONCAT_EQUAL, T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_INC, T_DEC], TRUE)) {
				$written[substr($text, 1)] = TRUE;
			}

		}

		return array_intersect_key($declared, $written);

	}

}
?>
