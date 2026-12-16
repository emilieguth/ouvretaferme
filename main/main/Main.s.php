<?php
namespace main;

class MainSetting extends \Settings {

	const MAINTENANCE = FALSE;

	// Un rendu PDF relâche son verrou en sortant, même en échec : ce délai ne borne que le verrou d'un
	// processus mort en plein rendu, que rien d'autre ne relâcherait.
	const PDF_LOCK_TIMEOUT = 300;

	// Sur une instance coupée, ouverte à des visiteurs que personne ne connaît, le nombre de Chrome lancés en même
	// temps par l'installation et la durée d'un rendu, en secondes (main\ChromeLib). Valeurs taillées pour un
	// serveur de 4 cœurs qui sert 8 processus PHP, décidées le 2026-11-14.
	const CHROME_MAX = 2;
	const CHROME_TIMEOUT = 60;

	// Où mène « Quitter la démo » : le site de production, écrit en clair parce que la démo ne connait que son
	// propre domaine.
	const DEMO_EXIT = 'https://www.ouvretaferme.org';

	// Ouvre la fenêtre des CGU et la ligne d'acceptation sous les envois qu'une IA peut lire (`TosLib::$popup`) :
	// document/cgu.pdf porte alors la dernière version déclarée dans UserSetting::$tos
	const CGU_POPUP = (LIME_ENV !== ENV_DEV);

	const LIMIT_TRAINING = '2025-01-10';

	const URL_PHOTOS = 'https://www.dropbox.com/scl/fo/z3nkaufqkik90d0xs0b6q/h?rlkey=b69944c6ui40ck22gi6lk2imb&dl=0';

	const URL_ASSOCIATION = 'https://asso.ouvretaferme.org';

	// Le salon ne s'ouvre qu'à un membre du serveur ; l'invitation, à tout le monde
	const URL_DISCORD_CHANNEL = 'https://discord.com/channels/1344219338684497961/1444680100548448307';
	const URL_DISCORD_INVITE = 'https://discord.gg/bdSNc3PpwQ';
	// Le salon comptabilité, visible du seul rôle que posent Gestion et Pilotage
	const URL_DISCORD_ACCOUNTING = 'https://discord.com/channels/1344219338684497961/1569064484339720332';

	// La caisse mobile revendique l'adresse de retour de sa connexion, /caisse-mobile/oauth, sur chaque domaine qui la
	// sert (`commercialisation/selling/page/wellKnown.p.php`), pour l'appli que désignent `$mobileAndroidFingerprints`
	// et `$mobileAppleTeam`.
	const MOBILE_APP = 'org.ouvretaferme.caisse';
	// Le client OAuth de la caisse mobile (`selling/configure/mobileClient`)
	const MOBILE_CLIENT_ID = 'caisse-mobile';

	const EMAIL_TEAM = 'contact@ouvretaferme.org';

	// L'envoi de MailLib, celui de la version publique ; base/mail garde les siens dans MailSetting
	public static $emailName;
	const EMAIL_FROM = 'ne-pas-repondre@ouvretaferme.org';
	const EMAIL_MAX_WIDTH = 700;

	// En dev, les seules adresses auxquelles un e-mail part.
	public static $emailDevSendOnly = [];

	const SAS = [
		'legalName' => 'SAS OTF',
		'legalForm' => 'Société par actions simplifiée',
		'capital' => 40000,
		'siren' => '102075736',
		'siret' => '10207573600011',
		'rcs' => 'Clermont-Ferrand',
		'vatNumber' => 'FR63102075736',
		'legalStreet1' => '21 rue de Pagnat',
		'legalPostcode' => '63450',
		'legalCity' => 'Saint-Amant-Tallende',
	];

	// La structure de la SAS dans le produit : elle encaisse pour la plateforme et facture les abonnements et les formations
	#[\ClosedSource]
	const ?int SAS_STRUCTURE = NULL;

	const EXPORT_PRIVATE_PATHS = [
		'main/subscription/', // décision du 05/10 : les abonnements ne sont pas publiés
		'main/admin/', // décision du 19/10 : les statistiques du parc ne sont pas publiées
		'main/analyze/', // décision du 09/10 : les analyses ne sont pas publiées
		'main/presentation/', // décision du 09/10 : les pages de présentation ne sont pas publiées
		'main/partner/', // décision du 03/11 : la facturation des partenaires de la SAS OTF n'est pas publiée
		'production/aid/', // décision du 03/11 : l'outil des aides agricoles et la veille de leur catalogue ne sont pas publiés
		'internal/mycelium/', // décision du 08/11 : le constat de la production rendu à Mycelium n'est pas publié
		'internal/agent/', // décision du 03/11 : la lecture de la production par les sessions de l'équipe n'est pas publiée
		'internal/yesterday/', // décision du 14/12 : la copie d'hier, son serveur et son entrée depuis la production ne sont pas publiés
		'main/main/page/yesterday.p.php', // la route de hier que la production signe encore, jusqu'au passage des deux secrets au package
		'main/main/conf/rewrite/yesterday.cfg', // le relais du vhost de hier, jusqu'à ce que son serveur inclue celui du package
		'connector/', // décision du 24/11 : les services propres à l'exploitant, de ses fournisseurs d'envoi à la télétransmission aux impôts et à la veille des textes de droit, ne sont pas publiés
		'community/', // décision du 06/12 : la communauté, son forum, son exploration et sa modération, n'est pas publiée
		// Décision du 14/12 : le bac à sable, son canal depuis la production, son import, sa purge, ses routes et ses écrans ne sont pas publiés ; le format de la copie d'une structure de formation l'est, dans base/portability
		'base/sandbox/',
		'main/main/conf/rewrite/sandbox.cfg', // le vhost du bac à sable
		'main/main/conf/crontab/sandbox', // la crontab du bac à sable
		'main/main/test/SandboxCrontabSentinel.t.php',
		'accounting/company/lib/Sandbox.o.php', // répond à l'événement du package, fermé
		'accounting/company/test/SandboxReference.t.php',
		'commercialisation/payment/test/MethodReferenceFill.t.php',
		// Les migrations du bac à sable nomment ses classes ou ses tables : sans le package, `data/upgrade` tomberait sur elles en erreur. La production, qui déploie l'arbre entier, les garde.
		'commercialisation/payment/migration/2026-11-23-bac-a-sable-moyens-de-paiement.php',
		'migration/2026-11-17-bac-a-sable-canal.php',
		'migration/2026-11-17-bac-a-sable-installation.php',
		'migration/2026-11-17-bac-a-sable-ouverture.php',
		'migration/2026-11-21-bac-a-sable-identite-fictive.php',
		'migration/2026-11-21-bac-a-sable-structures-de-test.php',
		'migration/2026-11-23-bac-a-sable-dernier-appel.php',
		'migration/2026-11-23-bac-a-sable-unites.php',
		'migration/2026-11-26-bac-a-sable-essai-amap.php',
		'migration/2026-12-08-bac-a-sable-exemples-table-retiree.php',
		'.github/', // les workflows lisent des secrets du dépôt de l'équipe et poussent ses assets
		'*CLAUDE.md', // décision du 25/10 : les consignes de l'équipe, que l'export publie en kit, sans les passages qui ne valent que pour elle
		'base/scene/upload/*/SKILL.md', // décision du 25/10 : même raison
		'migration/*.md', // journal de ce qui a été joué sur la production ; ses scripts .php sont publiés, `data/upgrade` les joue sur toute installation, sauf ceux du bac à sable, plus haut
		'*/page/configure/*', // scripts à usage unique sur la production
		'main/main/conf/demo/', // décision du 16/12 : les procédures du serveur de la démo, jouées en root, ne sont pas publiées
		'main/main/conf/rewrite/demo.cfg', // le vhost de la démo, comme celui du bac à sable
		'commercialisation/selling/lib/Demo.l.php', // la part des ventes dans la recopie de la démo, que seul le bac à sable appelle
		'commercialisation/selling/test/DemoExcludedDocument.t.php',
		'.claude/', // outillage interne de l'équipe, publié sous une forme dérivée
		// Décision du 25/11 : data est publié pour son moteur de migrations et ses règles d'anonymisation, que lisent la démonstration et l'export du bac à sable ; ce qui ne sert que l'exploitant ne l'est pas (ClosedBoundarySentinel::CLOSED_CLASSES)
		'internal/data/data.yml', // ses trois modules sont fermés
		'internal/data/module/', // le journal de la plateforme agréée, celui des connexions bancaires et les compteurs de l'administration
		'internal/data/Data.s.php', // les clés des compteurs, lues par les seuls packages fermés
		'internal/data/lib/Analytics.l.php',
		'internal/data/PdpHistory.s.php', // la durée de conservation du journal de la plateforme agréée
		'internal/data/lib/PdpHistory.l.php',
		'internal/data/ui/PdpHistory.u.php',
		'internal/data/ui/Alert.u.php', // son seul message est celui du journal
		'internal/data/lib/Personal.l.php', // l'empreinte des données nominatives des scripts de diagnostic, privés
		'internal/data/test/Personal.t.php',
		'internal/data/page/cron/', // la purge du journal et le calcul des compteurs
		'internal/data/lib/AnonymizeCopy.l.php', // la copie anonymisée des sauvegardes de la production
		'internal/data/page/anonymize.p.php',
		'internal/data/test/Anonymize.t.php',
		'internal/data/test/AnonymizeFixture.t.php',
		'internal/data/anonymize-structures.txt', // nomme des structures de l'exploitant
		'internal/data/check/', // contrôles à lancer sur le serveur de l'exploitant avant une mise en production
		'accounting/invoicing/ui/Admin.u.php', // l'écran du journal de la plateforme agréée, lu par la seule page d'administration
		// La comptabilité et la commercialisation se publient (décision du 22/11), sauf leurs packages fermés (ClosedBoundarySentinel::CLOSED_PACKAGES) et les fichiers qui suivent
		'accounting/training/',
		'commercialisation/local/',
		'accounting/vat/static/document/cerfa/', // les formulaires et notices de l'administration fiscale, relus par la seule sentinelle de la ligne suivante
		'accounting/vat/test/NoticeQuoteSentinel.t.php', // lit les notices du dossier privé ci-dessus
		'accounting/town/model/', // les modules et les fichiers Blender des modèles du bourg : l'écran ne lit que leur cuisson, `accounting/town/static/model/`
		'accounting/town/test/ModelSentinel.t.php', // compare les modules du dossier privé ci-dessus à leur cuisson
		'accounting/cash/lib/Stripe.o.php', // répondent aux seuls connecteurs Stripe et SumUp, fermés : publiés, ils feraient nommer ces deux packages par l'index des observateurs que la copie régénère, et l'export le refuse
		'accounting/cash/lib/Sumup.o.php',
		'commercialisation/payment/test/notificationTypeData.php', // ce que NotificationTypeSentinel sait du type payment-stripe, que payment ne déclare qu'avec le connecteur Stripe, fermé
		'base/media/static/js/forum-*', // les scripts d'envoi des types de média de la communauté, fermée (forum\MediaObserverLib), que base/media charge par le nom du type
		'*/page/admin/*', // décision du 05/10 : l'administration de OTF n'est pas publiée
		'*/view/admin/*', // vues des pages d'administration
		'*/lib/Admin.l.php', // lus par les seules pages d'administration
		'base/*/ui/Admin*.u.php', // lus par les seules pages d'administration
		'framework/api/ui/Admin.u.php', // lu par les seules pages d'administration
		'internal/securing/ui/Admin.u.php', // lu par les seules pages d'administration
		'base/*/static/css/admin.css', // chargés par les seules interfaces d'administration
		'framework/api/static/*/admin.*', // chargés par la seule interface d'administration
		'internal/*/static/js/admin.js', // chargés par les seules interfaces d'administration
		'base/structure/test/AdminProducerType.t.php', // éprouve un écran d'administration
		'base/structure/test/AdminUser.t.php', // éprouve un écran d'administration, et nomme le virement attendu des abonnements
		'base/structure/test/AdminNetwork.t.php', // éprouve la liste des structures de l'administration (AdminLib, AdminUi)
		'base/structure/test/FixtureStructure.t.php', // compte le décor hors des chiffres de l'administration (AdminLib::countStructures())
		'base/user/test/AdminWatch.t.php', // compare les SMS de la surveillance à leur texte, écrit par AdminWatchUi
		'framework/api/test/WebhookAdmin.t.php', // éprouve l'onglet Webhooks de l'administration de l'API (AdminUi)
		'base/structure/lib/Borrowed.l.php', // l'inventaire des données réelles que des tests empruntent à la copie de production : il nomme des structures de l'exploitant, et chaque test qui le lit reste privé avec lui (BorrowedSentinel)
		// Tests publiés qui nomment une classe que la copie publique n'emporte pas, l'atteignent par un intermédiaire, lisent un fichier privé ou citent en commentaire un nom ou un numéro que PublicDataSentinel refuse (ClosedBoundarySentinel::REACHING) : ils restent dans le dépôt, la copie publique ne les lance pas (décision du 24/10, ClosedBoundarySentinel les relève)
		'accounting/asset/test/Resume.t.php',
		'accounting/asset/test/ResumeDateConfigureAi.t.php',
		'accounting/bank/test/ReconciliationAccountedExplain.t.php',
		'accounting/company/test/AttackBench.t.php',
		'accounting/company/test/NatureAdmin.t.php',
		'accounting/financialYear/test/Feature.t.php',
		'accounting/financialYear/test/Review.t.php',
		'accounting/invoicing/test/EventReasonSanity.t.php',
		'accounting/invoicing/test/FacturxCerfa.t.php',
		'accounting/overview/test/MultiStructureBalance.t.php',
		'accounting/overview/test/OpenExerciseBalance.t.php',
		'accounting/preaccounting/test/FecCheckCli.t.php',
		'accounting/preaccounting/test/ReconcilePayment.t.php',
		'accounting/taxReturn/test/TaxSystemChangeFirstMicro.t.php',
		'base/dashboard/test/Create.t.php',
		'base/dashboard/test/Flag.t.php',
		'base/entry/test/IntentionSentinel.t.php',
		'base/hr/test/PresenceDeleteHrClosed.t.php',
		'base/note/test/Note.t.php',
		'base/note/test/NoteApi.t.php',
		'base/note/test/NoteTargetSentinel.t.php',
		'base/notification/test/NotificationDescribe.t.php',
		'base/notification/test/NotificationSetting.t.php',
		'base/notification/test/Notification.t.php',
		'base/product/test/Csv.t.php',
		'base/product/test/ProductDeleteEngaged.t.php',
		'base/product/test/ProductVariant.t.php',
		'base/product/test/ProductVignetteCopy.t.php',
		'base/product/test/ProductWeb.t.php',
		'base/product/test/Stock.t.php',
		'base/structure/test/AccessSection.t.php',
		'base/structure/test/ApiKeyPage.t.php',
		'base/structure/test/ApiUnlimited.t.php',
		'base/structure/test/BetaAmap.t.php',
		'base/structure/test/BorrowedSentinel.t.php',
		'base/structure/test/CommunityCreateHost.t.php',
		'base/structure/test/CrossDatabaseJoinSentinel.t.php',
		'base/structure/test/CrossDatabaseReferenceSentinel.t.php',
		'base/structure/test/Duplicate.t.php',
		'base/structure/test/DuplicateSentinel.t.php',
		'base/structure/test/FeatureBeta.t.php',
		'base/structure/test/FeatureHr.t.php',
		'base/structure/test/Fixture.t.php',
		'base/structure/test/FixtureSentinel.t.php',
		'base/structure/test/MenuAmap.t.php',
		'base/structure/test/MenuFindCategory.t.php',
		'base/structure/test/Profile.t.php',
		'base/structure/test/ProfileCommunityBound.t.php',
		'base/structure/test/RealStructureSentinel.t.php',
		'base/structure/test/School.t.php',
		'base/structure/test/StructureCreateSentinel.t.php',
		'base/structure/test/VatConfigured.t.php',
		'base/user/test/BanIpAdmin.t.php',
		'base/user/test/EmailAccessAdmin.t.php',
		'base/user/test/Tos.t.php',
		'base/user/test/UserAvatarUploadModerationAdmin.t.php',
		'commercialisation/amap/test/FeatureResume.t.php',
		'commercialisation/amap/test/Flag.t.php',
		'commercialisation/amap/test/SaleCreatedInit.t.php',
		'framework/api/test/AdminLog.t.php',
		'framework/dev/test/ApiSigningKeySentinel.t.php',
		'framework/dev/test/CreateOnceSentinel.t.php',
		'framework/dev/test/EnvironmentBranchSentinel.t.php',
		'framework/dev/test/LayerSentinel.t.php',
		'framework/dev/test/OrmSentinel.t.php',
		'framework/dev/test/PageRightSentinel.t.php',
		'framework/dev/test/PropertySentinel.t.php',
		'framework/dev/test/SchemaClassSentinel.t.php',
		'framework/dev/test/SchemaSentinel.t.php',
		'framework/dev/test/SqlInputSentinel.t.php',
		'framework/dev/test/StructureBoundInputSentinel.t.php',
		'framework/dev/test/TransactionSentinel.t.php',
		'framework/dev/test/WriteInGetSentinel.t.php',
		'framework/dev/test/WriteRightSentinel.t.php',
		'internal/data/test/MigrationFixtureSentinel.t.php',
		'internal/data/test/MigrationFormatSentinel.t.php',
		'internal/data/test/MigrationIdempotent.t.php',
		'internal/data/test/Schema.t.php',
		'internal/migration/test/HistoryAbsent.t.php',
		'internal/securing/test/Log.t.php',
		'internal/security/test/NginxScanSentinel.t.php',
		'main/learning/test/CatalogCircuitAdmin.t.php',
		'main/learning/test/CatalogFeaturedAdmin.t.php',
		'main/learning/test/DateEnrollmentChecksSubscription.t.php',
		'main/learning/test/DateEnrollmentStructure.t.php',
		'main/learning/test/DateEnrollmentSubscription.t.php',
		'main/learning/test/HelpArticlesPage.t.php',
		'main/learning/test/NetworkClassic.t.php',
		'main/learning/test/Offer.t.php',
		'main/learning/test/Pricing.t.php',
		'main/learning/test/ReviewModerationAdmin.t.php',
		'main/learning/test/SupervisorListAdmin.t.php',
		'main/learning/test/ThemeAdmin.t.php',
		'main/main/test/ClosedBoundarySentinel.t.php',
		'main/main/test/FrontierObserverSentinel.t.php',
		'main/main/test/OrdersPage.t.php',
		'main/website/test/DesignSubscription.t.php',
		'production/map/test/DecorUploadModeration.t.php',
		'production/planning/test/HarvestExplain.t.php',
		'production/planning/test/ReminderExplain.t.php',
		'crop/plant/test/CommunityDefaultPlant.t.php',
		'crop/plant/test/CommunityGuard.t.php',
		'crop/plant/test/PlantCommunityApi.t.php',
		'crop/series/test/UsageScopeApi.t.php',
		'production/toolbox/test/CompositionSale.t.php',
		// Tests de accounting/ et commercialisation/ qui nomment une classe d'un package fermé, ou dérivent d'un test qui reste privé, que la copie publique n'emporte pas (décision du 08/12) : ils restent privés jusqu'à leur découplage, un par un. Un test découplé ne nomme plus de classe fermée et ne dérive plus d'un test privé, ClosedBoundarySentinel relève alors sa ligne, qui se retire pour qu'il parte.
		'accounting/account/test/ConfigurationTaxReturnRof.t.php',
		'accounting/bank/test/Dashboard.t.php',
		'accounting/bank/test/ReconciliationCommission.t.php',
		'accounting/bank/test/ReconciliationDeadInvoicingCashed.t.php',
		'accounting/bank/test/ReconciliationPurchaseCardAi.t.php',
		'accounting/bank/test/ReconciliationRefundRequest.t.php',
		'accounting/bank/test/ReconciliationStripeLine.t.php',
		'accounting/cash/test/CardRegisterWait.t.php',
		'accounting/cash/test/CashAccountTransfer.t.php',
		'accounting/cash/test/CashAccountTransferApi.t.php',
		'accounting/cash/test/CashAccountTransferRollBack.t.php',
		'accounting/cash/test/CashflowRegisterList.t.php',
		'accounting/cash/test/ClosingBalanceNegative.t.php',
		'accounting/cash/test/ClosingEmpty.t.php',
		'accounting/cash/test/Dashboard.t.php',
		'accounting/cash/test/ImportAutomaticOffer.t.php',
		'accounting/cash/test/ImportRaw.t.php',
		'accounting/cash/test/ImportReconciliationLog.t.php',
		'accounting/cash/test/InitialCorrection.t.php',
		'accounting/cash/test/LinkReprise.t.php',
		'accounting/cash/test/PanelReader.t.php',
		'accounting/cash/test/Partner.t.php',
		'accounting/cash/test/PartnerEmpty.t.php',
		'accounting/cash/test/PartnerStructure.t.php',
		'accounting/cash/test/PaymentExternalId.t.php',
		'accounting/cash/test/PayoutLate.t.php',
		'accounting/cash/test/ReconciliateGroup.t.php',
		'accounting/cash/test/ReconciliateGroupSumup.t.php',
		'accounting/cash/test/ReconciliateLink.t.php',
		'accounting/cash/test/ReconciliateManualGuard.t.php',
		'accounting/cash/test/ReconciliatePassLockOrder.t.php',
		'accounting/cash/test/ReconciliatePassPartial.t.php',
		'accounting/cash/test/ReconciliateRollBack.t.php',
		'accounting/cash/test/RegisterBankRequired.t.php',
		'accounting/cash/test/RegisterExisting.t.php',
		'accounting/cash/test/RegisterIdReused.t.php',
		'accounting/cash/test/RegisterMethodReceived.t.php',
		'accounting/cash/test/RegisterPaymentMethod.t.php',
		'accounting/cash/test/RegisterReactivate.t.php',
		'accounting/cash/test/RegisterSaleCreate.t.php',
		'accounting/cash/test/Regularization.t.php',
		'accounting/cash/test/Reprise.t.php',
		'accounting/cash/test/RepriseRelease.t.php',
		'accounting/cash/test/SuggestionImportLog.t.php',
		'accounting/cash/test/SuggestionInvoicing.t.php',
		'accounting/cash/test/SuggestionInvoicingImport.t.php',
		'accounting/cash/test/SuggestionMarketZero.t.php',
		'accounting/cash/test/SuggestionPayout.t.php',
		'accounting/cash/test/SuggestionRestore.t.php',
		'accounting/cash/test/Todo.t.php',
		'accounting/cash/test/TodoBankRefresh.t.php',
		'accounting/cash/test/TodoGestures.t.php',
		'accounting/cash/test/TransactionReconciliablePayment.t.php',
		'accounting/cash/test/WaitingDeadInvoicing.t.php',
		'accounting/cash/test/WaitingReconciliable.t.php',
		'accounting/company/test/AccountingHelp.t.php',
		'accounting/company/test/DictionaryItem.t.php',
		'accounting/company/test/DictionaryItemFixture.t.php',
		'accounting/company/test/NotInstalledAccounting.t.php',
		'accounting/company/test/Reset.t.php',
		'accounting/company/test/ResetModuleSentinel.t.php',
		'accounting/company/test/ResetValidated.t.php',
		'accounting/company/test/SandboxTestStructure.t.php',
		'accounting/financialYear/test/ClosingDeferralClass.t.php',
		'accounting/financialYear/test/ClosingDeferralSubscription.t.php',
		'accounting/financialYear/test/DeleteTaxReturn.t.php',
		'accounting/financialYear/test/FecPieceRef.t.php',
		'accounting/financialYear/test/ResultAllocationProofOffer.t.php',
		'accounting/financialYear/test/TrialClosedNotice.t.php',
		'accounting/help/test/MaskSentinel.t.php',
		'accounting/invoicing/test/AcceptSynchronize.t.php',
		'accounting/invoicing/test/AccountingHistory.t.php',
		'accounting/invoicing/test/AdminLogEscape.t.php',
		'accounting/invoicing/test/CashedAfterSending.t.php',
		'accounting/invoicing/test/CashedDate.t.php',
		'accounting/invoicing/test/CashedWhileExpired.t.php',
		'accounting/invoicing/test/Dashboard.t.php',
		'accounting/invoicing/test/InvoiceElectronicAddress.t.php',
		'accounting/invoicing/test/InvoiceStructureAddressProposed.t.php',
		'accounting/invoicing/test/InvoicingApi.t.php',
		'accounting/invoicing/test/InvoicingDepositPayment.t.php',
		'accounting/invoicing/test/InvoicingFigures.t.php',
		'accounting/invoicing/test/InvoicingPdpApi.t.php',
		'accounting/invoicing/test/InvoicingWithoutToken.t.php',
		'accounting/invoicing/test/LifecyclePaid.t.php',
		'accounting/invoicing/test/ListDirectDebitFigures.t.php',
		'accounting/invoicing/test/PaymentSent.t.php',
		'accounting/invoicing/test/Queue.t.php',
		'accounting/invoicing/test/ReasonRefused.t.php',
		'accounting/invoicing/test/SearchThirdParty.t.php',
		'accounting/invoicing/test/StatusUnderway.t.php',
		'accounting/invoicing/test/SummaryEscape.t.php',
		'accounting/preaccounting/test/DeadInvoicing.t.php',
		'accounting/preaccounting/test/FecCreditNote.t.php',
		'accounting/preaccounting/test/FecInvoicingDeposit.t.php',
		'accounting/preaccounting/test/HiddenInvoicing.t.php',
		'accounting/preaccounting/test/SuggestionPurchaseMethod.t.php',
		'accounting/proof/test/Collect.t.php',
		'accounting/proof/test/DepositInlineOffer.t.php',
		'accounting/proof/test/Distinct.t.php',
		'accounting/proof/test/EmailAddress.t.php',
		'accounting/proof/test/EmailRefusal.t.php',
		'accounting/proof/test/File.t.php',
		'accounting/proof/test/FolderBatch.t.php',
		'accounting/proof/test/Presentation.t.php',
		'accounting/proof/test/Proof.t.php',
		'accounting/proof/test/ProofExpires.t.php',
		'accounting/proof/test/ProofGesture.t.php',
		'accounting/proof/test/ProofOffer.t.php',
		'accounting/proof/test/ProofOfferFixture.t.php',
		'accounting/proof/test/ProofReadGestures.t.php',
		'accounting/proof/test/ProofTrial.t.php',
		'accounting/proof/test/ReadOffer.t.php',
		'accounting/proof/test/SecuringLog.t.php',
		'accounting/proof/test/TrashOffer.t.php',
		'accounting/thirdParty/test/AddressDirectory.t.php',
		'accounting/town/test/Entry.t.php',
		'accounting/vat/test/Ca12aEdi.t.php',
		'accounting/vat/test/Ca3Edi.t.php',
		'accounting/vat/test/DeclarationPurchaseEntry.t.php',
		'accounting/vat/test/EdiCampaign.t.php',
		'accounting/vat/test/EdiCheckSentinel.t.php',
		'accounting/vat/test/RefundEdi.t.php',
		'commercialisation/amap/test/AmapClose.t.php',
		'commercialisation/amap/test/BureauHostServed.t.php',
		'commercialisation/amap/test/CloseFinish.t.php',
		'commercialisation/amap/test/CloseRefused.t.php',
		'commercialisation/amap/test/CloseRemoves.t.php',
		'commercialisation/amap/test/ContractPaymentSchedule.t.php',
		'commercialisation/amap/test/ContractTunnelPayment.t.php',
		'commercialisation/amap/test/HomeWallet.t.php',
		'commercialisation/amap/test/HostServed.t.php',
		'commercialisation/amap/test/Membership.t.php',
		'commercialisation/amap/test/MembershipDueTone.t.php',
		'commercialisation/amap/test/RemindPayment.t.php',
		'commercialisation/amap/test/SaleCancel.t.php',
		'commercialisation/amap/test/ScheduleCardAllocation.t.php',
		'commercialisation/amap/test/Sheet.t.php',
		'commercialisation/amap/test/SubscriptionPage.t.php',
		'commercialisation/external/test/Waiting.t.php',
		'commercialisation/pass/test/CardEmpty.t.php',
		'commercialisation/pass/test/CustomerSpaceBasket.t.php',
		'commercialisation/pass/test/InvoiceRefused.t.php',
		'commercialisation/pass/test/OfferShop.t.php',
		'commercialisation/pass/test/PartialPayment.t.php',
		'commercialisation/pass/test/ShopSubscribe.t.php',
		'commercialisation/pass/test/WalletDebit.t.php',
		'commercialisation/payment/test/CommunitySaleApiSentinel.t.php',
		'commercialisation/payment/test/DateEnrollmentPayment.t.php',
		'commercialisation/payment/test/DateEnrollmentRefund.t.php',
		'commercialisation/payment/test/DateEnrollmentSaleCreditNote.t.php',
		'commercialisation/payment/test/LinkManualPayment.t.php',
		'commercialisation/payment/test/LinkSaleDeleted.t.php',
		'commercialisation/payment/test/LinkWallet.t.php',
		'commercialisation/payment/test/OverpaidBadge.t.php',
		'commercialisation/payment/test/Partner.t.php',
		'commercialisation/payment/test/PartnerEmpty.t.php',
		'commercialisation/payment/test/PaymentElementUnionSentinel.t.php',
		'commercialisation/payment/test/PaymentOnlineExternalId.t.php',
		'commercialisation/payment/test/Terminal.t.php',
		'commercialisation/payment/test/WebhookConnection.t.php',
		'commercialisation/selling/test/ApiLockReadTour.t.php',
		'commercialisation/selling/test/CampaignLimitOffers.t.php',
		'commercialisation/selling/test/CampaignWeekLimitAtSend.t.php',
		'commercialisation/selling/test/CancelRefusedInvoice.t.php',
		'commercialisation/selling/test/CreditNoteReference.t.php',
		'commercialisation/selling/test/CustomerColumnSentinel.t.php',
		'commercialisation/selling/test/MarketDeviceCanceledSetAside.t.php',
		'commercialisation/selling/test/MarketDeviceCard.t.php',
		'commercialisation/selling/test/MarketDeviceCharge.t.php',
		'commercialisation/selling/test/MarketDeviceChargeDelay.t.php',
		'commercialisation/selling/test/MarketDeviceChargeEngine.t.php',
		'commercialisation/selling/test/MarketDeviceChargeFixture.t.php',
		'commercialisation/selling/test/MarketDeviceChargeFree.t.php',
		'commercialisation/selling/test/MarketDeviceChargeLock.t.php',
		'commercialisation/selling/test/MarketDeviceChargeRemainder.t.php',
		'commercialisation/selling/test/MarketDeviceClose.t.php',
		'commercialisation/selling/test/MarketDeviceDraftRecord.t.php',
		'commercialisation/selling/test/MarketDeviceDraftTransfer.t.php',
		'commercialisation/selling/test/MarketDevicePointAfterPaid.t.php',
		'commercialisation/selling/test/MarketDeviceReplacePayment.t.php',
		'commercialisation/selling/test/MarketDeviceReplacePaymentApi.t.php',
		'commercialisation/selling/test/MarketDeviceResumeWithCheckout.t.php',
		'commercialisation/selling/test/MarketDeviceScreen.t.php',
		'commercialisation/selling/test/MarketDeviceSession.t.php',
		'commercialisation/selling/test/MarketDeviceSettings.t.php',
		'commercialisation/selling/test/MarketDeviceShellPage.t.php',
		'commercialisation/selling/test/MarketDeviceUncertainRead.t.php',
		'commercialisation/selling/test/MarketMobileApi.t.php',
		'commercialisation/selling/test/MarketPointing.t.php',
		'commercialisation/selling/test/NotInstalledDocument.t.php',
		'commercialisation/selling/test/SaleIntention.t.php',
		'commercialisation/shop/test/CardMinimum.t.php',
		'commercialisation/shop/test/DesignSubscription.t.php',
		'commercialisation/shop/test/HostedNavSentinel.t.php',
		'commercialisation/shop/test/Public.t.php',
		'commercialisation/shop/test/SaleWebhook.t.php',
		'commercialisation/shop/test/SandboxPurge.t.php',
		'commercialisation/shop/test/SharedCard.t.php',
		'commercialisation/shop/test/SharedCardEmpty.t.php',
		'commercialisation/shop/test/SharedCardFixture.t.php',
		'commercialisation/shop/test/SharedCardPaymentAi.t.php',
		'commercialisation/shop/test/SharedCardPaymentRollBackAi.t.php',
		'commercialisation/shop/test/SharedCardSubscription.t.php',
		'commercialisation/shop/test/ShopSharedSubscription.t.php',
	];

	/**
	 * Un motif finissant par `/` désigne un répertoire depuis la racine, les autres se lisent comme
	 * une pathspec git, où `*` traverse les `/`.
	 */
	public static function isExportPrivate(string $file, array $patterns = self::EXPORT_PRIVATE_PATHS): bool {

		foreach($patterns as $pattern) {

			if(str_ends_with($pattern, '/') ? str_starts_with($file, $pattern) : fnmatch($pattern, $file)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le chemin, sous `main/static/`, d'une version d'un document versionné (`cgu`, `cgv`) : la dernière clé de
	 * `$versions` est servie sous `document/<nom>.pdf`, chacune des précédentes sous `document/v<numéro>/<nom>.pdf`,
	 * qui ne se réécrit plus une fois la suivante publiée.
	 */
	public static function getDocumentPath(string $document, array $versions, int $version): string {

		if($version === array_key_last($versions)) {
			return 'document/'.$document.'.pdf';
		} else {
			return 'document/v'.$version.'/'.$document.'.pdf';
		}

	}

	// Le verrou de l'instance, distinct de l'environnement : une installation qui le porte ne doit joindre aucun
	// service tiers et doit marquer tout PDF. Seul son secret.c.php le pose, et rien ne le retire, pour qu'aucun
	// code chargé ensuite ne puisse rouvrir une instance que son secret a coupée. Se poser scelle CurlLib dans le
	// même geste : il n'existe aucun instant où l'instance se dit coupée avec ses requêtes encore ouvertes.
	private static bool $cutOff = FALSE;

	public static function cutOff(): void {
		self::$cutOff = TRUE;
		\util\CurlLib::seal();
	}

	// Hier refuse tout envoi d'e-mail par un message, avant qu'un document ne se marque envoyé (décidé le 2026-12-02) :
	// la coupure jetterait l'e-mail en silence, et l'écran le dirait parti.
	public static bool $mailOpen = TRUE;

	// Ni la démo, ni le bac à sable, ni hier ne s'indexent : leurs pages publiques copient celles de la production.
	// Une propriété et non une constante : un test la ferme pour lire le robots.txt d'une telle installation.
	public static bool $indexed = (LIME_ENV !== ENV_DEMO and LIME_ENV !== ENV_SANDBOX and LIME_ENV !== ENV_YESTERDAY);

	// Sur le bac à sable, aucun fichier ne se dépose (décidé le 2026-11-17), comme sur la démo : un serveur public
	// n'offre pas son disque. Hier le garde ouvert (décidé le 2026-11-26) : on n'y entre que par un lien ouvert depuis
	// la production, et un fichier déposé disparait avec le reste à la restauration de la nuit. Une propriété et non
	// une constante : un test la ferme pour jouer le refus.
	public static bool $uploadOpen = (LIME_ENV !== ENV_SANDBOX);

	// Sur le bac à sable, aucune page ne sert un visiteur sans session (décidé le 2026-11-20) : on n'y entre que par
	// un lien ouvert depuis la production, et l'inscription, la connexion et les pages publiques n'y ont rien à
	// montrer. Fermé par le bloc du bac à sable de main/Lime.s.php, déjà déclaré dans EnvironmentBranchSentinel, plutôt
	// que par une lecture neuve de l'environnement ici. Une propriété et non une constante : un test la ferme.
	public static bool $anonymousOpen = TRUE;

	// Sur le bac à sable, une bande jaune en tête de chaque page dit où l'on est et en fait sortir (décidé le
	// 2026-11-21) : ses pages copient celles de la production, et une saisie faite là n'y arrive jamais. Posé par le
	// bloc du bac à sable de main/Lime.s.php, comme `$anonymousOpen`. Une propriété et non une constante : un test
	// l'ouvre.
	public static bool $sandboxBand = FALSE;

	// Sur la démo, la même bande, en pervenche, dit où l'on est et mène à `DEMO_EXIT` (décidé le 2026-11-28) : elle
	// remplace les boutons « Quitter la démo » des barres. Posé par le bloc de la démo de main/Lime.s.php, comme
	// `$sandboxBand`. Une propriété et non une constante : un test l'ouvre.
	public static bool $demoBand = FALSE;

	// Les empreintes SHA-256 des certificats qui signent l'appli Android de la caisse, et l'identifiant d'équipe Apple
	// qui la publie : le système n'ouvre l'adresse de retour de la connexion que dans une appli signée ainsi, qui reçoit
	// alors le code de connexion du client officiel. Tant qu'ils sont vides, l'installation ne confie l'adresse à
	// aucune appli, et NULL ne vaut jamais « toute équipe ». Posés par le bloc de l'installation dans main/Lime.s.php,
	// comme `$anonymousOpen`. Des propriétés et non des constantes : un test les pose.
	public static array $mobileAndroidFingerprints = [];
	public static ?string $mobileAppleTeam = NULL;

	// Sur le bac à sable, l'accueil d'un compte s'arrête à ses structures (décidé le 2026-11-24) : formations, encarts,
	// blog, aide du jeu et espace client y copient ceux de la production, et un geste fait là n'y arrive jamais. Fermé
	// par le bloc du bac à sable de main/Lime.s.php, comme `$anonymousOpen`. Une propriété et non une constante : un
	// test la ferme.
	public static bool $homeExtrasOpen = TRUE;

	// La communauté ouverte à un compte, lue par `ForumLib::isOpen()`, qui la ferme d'abord sans le package forum. Une
	// closure et non une constante : un test la pose, puis remet celle qu'il a trouvée.
	public static \Closure $forumOpen;

	// La communauté se promeut hors de ses pages, sur l'accueil, le parcours de création d'une structure, sa page
	// d'arrivée et les fonctionnalités (`ForumLib::isPromoted()`) : en dev seulement jusqu'à l'ouverture de la Discussion
	// (décidé le 2026-12-14), où la communauté ne sert encore que ses instantanés et ses nouveautés. Une propriété et non
	// une constante : un test la pose.
	public static bool $forumPromoted = (LIME_ENV === ENV_DEV);

	// L'adaptateur de la clé d'entrée sur hier, que le secret appelle encore le temps que les deux secrets passent à
	// `\yesterday\YesterdaySetting::setLoginKey()` (migration/2026-12-14-hier-package-ferme.md) : le même nom de clé,
	// le même seuil, et le drapeau que le package lit tant que l'adaptateur vit.
	const YESTERDAY_LOGIN_KEY = 'yesterday-login';
	const YESTERDAY_LOGIN_KEY_MIN = 32;

	private static bool $hasYesterdayLoginKey = FALSE;

	// L'origine de la production, d'où partent les liens et les formulaires d'entrée sur hier et sur le bac à sable,
	// que ces installations exigent à l'égalité, et où leur déconnexion ramène. Une propriété et non une constante :
	// un test la change pour jouer le refus.
	public static string $productionOrigin = 'https://www.ouvretaferme.org';

	// Le client officiel de l'API, celui des applis de la caisse. Hier le ferme dans son bloc de main/Lime.s.php
	// (décidé le 2026-11-27) : il choisit sa structure par l'en-tête X-Structure, hors des structures auxquelles le
	// formulaire d'entrée borne la session. Une propriété et non une constante : un test la ferme.
	public static bool $officialOpen = TRUE;

	// Sur hier, une archive de ventes ou de caisse ne se génère ni ne se télécharge (décidé le 2026-11-29) : sa
	// signature est celle de la production, que les clés propres à hier ne vérifient pas, et une archive générée là
	// disparaitrait à la restauration de la nuit. Posé par le même bloc. Une propriété et non une constante : un test
	// la ferme.
	public static bool $archiveOpen = TRUE;

	// Ce qu'une installation fermée aux visiteurs sert encore sans session, sous la clé `<request>:<name>` que rend
	// la page résolue (`\Page::getRequest()`, `\Page::getName()`) : le nom d'une route de main/route.c.php est sa clé.
	// Une route distante est admise par son type, signée par le serveur qui l'appelle. Les pages d'un chemin privé
	// (`EXPORT_PRIVATE_PATHS`) s'inscrivent dans `ANONYMOUS_SERVED_CLOSED`, les autres ici.
	const ANONYMOUS_SERVED = [
		'api/index:index' => 'l\'API, que son jeton d\'accès ouvre, sans session',
		'selling/market:/caisse/coquille' => 'la coquille de la caisse, demandée sans cookie par l\'appareil d\'un compte connecté, ne porte aucune donnée',
		'selling/market:/caisse/service-worker.js' => 'le script du service worker de la caisse, demandé de même',
		'main/seo:/robots.txt' => 'les robots y lisent de n\'indexer aucune page',
		'dev/minify:/minify/{version}/{filename}' => 'la feuille de style et le script des pages, celle du refus comprise, que PHP construit à leur première demande après une mise en production et que le service worker de la caisse demande sans cookie : faits des seuls fichiers de static/, ils ne portent aucune donnée',
	];

	// Ce que la même installation sert encore sans session, sous la même clé, quand la page vit sous un chemin privé
	// (`EXPORT_PRIVATE_PATHS`) : la copie publique n'a pas ces pages, l'export vide la liste.
	#[\ClosedSource]
	const ANONYMOUS_SERVED_CLOSED = [];

	// Le bac à sable reçoit la connexion de l'appli de la caisse (décidé le 2026-12-07) : ce que le téléphone et son
	// système demandent sans cookie s'ajoute là à `ANONYMOUS_SERVED`, sous la même clé. Hier, fermé aux visiteurs lui
	// aussi, ne le sert pas. La page d'autorisation n'y est pas : elle demande la session du compte qui consent.
	const ANONYMOUS_SERVED_MOBILE = [
		'selling/wellKnown:/.well-known/assetlinks.json' => 'Android y lit, sans cookie, à quelle appli le domaine confie l\'adresse de retour de la connexion : des empreintes publiques, aucune donnée',
		'selling/wellKnown:/.well-known/apple-app-site-association' => 'iOS y lit la même chose, de même',
		'api/token:/api/oauth/token' => 'l\'appli y échange sans cookie le code de la connexion contre son jeton, le vérificateur PKCE tient lieu de droit',
		'api/token:/api/oauth/revoke' => 'l\'appli y révoque sans cookie son jeton, qui tient lieu de droit',
	];

	// Posé par le bloc du bac à sable de main/Lime.s.php, comme `$anonymousOpen`. Une propriété et non une constante :
	// un test l'ouvre.
	public static bool $anonymousMobileOpen = FALSE;

	public static function isCutOff(): bool {
		return self::$cutOff;
	}

	/**
	 * L'adaptateur de `\yesterday\YesterdaySetting::setLoginKey()`, que le secret appelle encore. Une valeur trop
	 * courte retire la clé au lieu de la poser, comme la méthode du package.
	 */
	public static function setYesterdayLoginKey(string $value): void {

		if(strlen($value) < self::YESTERDAY_LOGIN_KEY_MIN) {
			\Lime::setRemoteKey(self::YESTERDAY_LOGIN_KEY, NULL);
			self::$hasYesterdayLoginKey = FALSE;
			return;
		}

		\Lime::setRemoteKey(self::YESTERDAY_LOGIN_KEY, $value);
		self::$hasYesterdayLoginKey = TRUE;

	}

	public static function hasYesterdayLoginKey(): bool {
		return self::$hasYesterdayLoginKey;
	}

	// La démo et le bac à sable partagent le Redis de leur serveur : chacune y range ses sessions et ses caches sous
	// son préfixe, que main/Lime.s.php pose après le secret. Un secret réécrit ne peut donc ni l'oublier ni prendre
	// celui de l'autre, ce qui donnerait à chacune les sessions de l'autre. La bascule de la nuit de la démo vide
	// les clés sous `demo:`.
	const REDIS_PREFIX = [
		ENV_DEMO => 'demo:',
		ENV_SANDBOX => 'sandbox:',
	];

	public static ?\user\User $onlineUser = NULL;

	// Le dossier d'arrivée change avec le compte et l'hôte, dans le secret, le jour où les sauvegardes changent de
	// serveur : une constante changée enverrait au serveur d'avant un dossier qu'il refuse dès le déploiement. Un
	// secret qui assigne le tableau sans 'directory' vaut le défaut, que BackupLib::getServerDirectory() repose.
	public static array $backupServer = ['user' => NULL, 'hostname' => NULL, 'directory' => BackupLib::SERVER_BACKUP_DIR];
	public static array $crypt = [];
	public static array $hmacKeys = [];

	public static ?int $onlineSeason = NULL;

	public static $discord = [
		'clientId' => '',
		'clientSecret' => '',
		'botToken' => '',
		'guildId' => '',
	];

}

// Name shown as email sender
MainSetting::$emailName = \L::getVariable('siteName');

// La communauté dit seule à qui elle s'ouvre (`\forum\ForumSetting::$open`).
MainSetting::$forumOpen = fn(\user\User $eUser): bool => ForumLib::isOpenByForum($eUser);
?>
