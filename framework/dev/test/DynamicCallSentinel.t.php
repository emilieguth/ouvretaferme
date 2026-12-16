<?php
namespace dev;

/**
 * Règle du « Style PHP » de .claude/rules/code.md : un appel se lit sur place.
 *
 * Ce qu'un fichier appelle doit se lire dans son texte, sans exécuter le code : une fonction par son
 * nom ou par une `\Closure`, une méthode et une propriété par leur nom. Un nom qui se calcule échappe
 * à la porte des appels, à la recherche d'un appelant et à la relecture d'une contribution, qui ne
 * peuvent plus dire ce que le code fait. Les fonctions qui lancent un programme du système suivent
 * le même régime : une de plus se déclare, avec sa raison, fichier par fichier.
 *
 * `new $classe` et `$classe::` relèvent de la règle voisine, « une variable de classe se résout sur
 * place », que tient la porte des appels de `/push`.
 *
 * Lancement : dev/test package=dev file=DynamicCallSentinel
 */
class DynamicCallSentinelTest extends SentinelTest {

	/**
	 * Les fonctions natives qui prennent un rappel, et la position de ce rappel parmi leurs arguments.
	 */
	const CALLBACK_FUNCTIONS = [
		'array_map' => 0,
		'array_filter' => 1,
		'array_walk' => 1,
		'array_walk_recursive' => 1,
		'array_reduce' => 1,
		'usort' => 1,
		'uasort' => 1,
		'uksort' => 1,
		'preg_replace_callback' => 1,
		'iterator_apply' => 1,
		'register_shutdown_function' => 0,
		'set_error_handler' => 0,
		'set_exception_handler' => 0,
		'spl_autoload_register' => 0,
	];

	const CALL_USER_FUNCTIONS = ['call_user_func', 'call_user_func_array', 'forward_static_call', 'forward_static_call_array'];

	const EXECUTION_FUNCTIONS = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec'];

	/*
	 * L'existant, fichier par fichier. Le cadriciel s'appuie sur des noms calculés (les étapes de
	 * `build()`, les événements de `Package`, les gabarits) et ne se redresse qu'avec son propriétaire.
	 * Les rappels natifs par chaîne et les commandes du système sont trop nombreux pour partir d'un
	 * coup : ils baissent par paquets.
	 */
	const VARIABLE_VARIABLE = [
		'framework/dev/test/TestRunner.t.php' => 2,
	];
	const DYNAMIC_MEMBER = [
		'accounting/financialYear/lib/Reprise.l.php' => 1,
		'accounting/proof/test/ProofValues.t.php' => 2,
		'base/dashboard/lib/Dashboard.l.php' => 2,
		'base/user/lib/GeoLite/Metadata.php' => 1,
		'commercialisation/amap/test/Flag.t.php' => 1,
		'commercialisation/amap/test/Settings.t.php' => 2,
		'commercialisation/external/test/Import.t.php' => 4,
		'commercialisation/shop/module/Shop.e.php' => 1,
		'framework/core/Data.php' => 3,
		'framework/core/Module.php' => 3,
		'framework/core/Package.php' => 1,
		'framework/core/Template.php' => 3,
		'framework/dev/lib/ApiDoc.l.php' => 2,
		'framework/dev/lib/Test.l.php' => 1,
		'framework/util/ui/Form.u.php' => 1,
		'internal/data/lib/Migrate.l.php' => 1,
		'main/admin/lib/Statistic.l.php' => 1,
		'production/map/test/SceneTeam.t.php' => 2,
		'production/series/test/WorkMoveTool.t.php' => 1,
	];
	const CALL_USER_FUNCTION = [
		'framework/core/Test.php' => 2,
		'framework/util/ui/Form.u.php' => 22,
	];
	const CALLABLE_TYPE = [
		// uasort() et uksort() surchargent ArrayIterator, qui impose callable (un type plus étroit est une erreur fatale)
		'framework/core/Data.php' => 6,
		'framework/core/Function.php' => 2,
		'framework/core/Module.php' => 2,
		'framework/core/Page.php' => 1,
		'framework/core/Reflection/ReflectionPackage.php' => 1,
		'framework/core/Test.php' => 1,
		'framework/storage/lib/Server.l.php' => 4,
	];
	const STRING_CALLBACK = [
		'accounting/account/test/AncillaryRoute.t.php' => 1,
		'accounting/asset/page/expense.p.php' => 1,
		'accounting/asset/page/index.p.php' => 1,
		'accounting/asset/test/QuickAcquisitionVat.t.php' => 1,
		'accounting/asset/test/SaleOnDelivery.t.php' => 1,
		'accounting/bank/lib/Cashflow.l.php' => 2,
		'accounting/bank/page/import.p.php' => 1,
		'accounting/bank/page/reconciliation.p.php' => 2,
		'accounting/bank/test/SearchEmpty.t.php' => 1,
		'accounting/cash/page/configure/fecDraft.p.php' => 1,
		'accounting/cash/test/RegisterSaleCreate.t.php' => 1,
		'connector/stripe/test/StripeLedger.t.php' => 1,
		'accounting/company/page/accountingHelp.p.php' => 1,
		'accounting/company/test/NatureAdmin.t.php' => 1,
		'accounting/financialYear/lib/Import.l.php' => 2,
		'accounting/financialYear/lib/Inventory.l.php' => 3,
		'accounting/financialYear/lib/Reconciliation.l.php' => 1,
		'accounting/financialYear/lib/ResultAllocation.l.php' => 1,
		'accounting/financialYear/test/ClosingAccrualProof.t.php' => 1,
		'accounting/financialYear/test/ClosingBank.t.php' => 1,
		'accounting/financialYear/test/ClosingChecks.t.php' => 1,
		'accounting/financialYear/test/ClosingLoanDebit.t.php' => 3,
		'accounting/financialYear/test/ClosingPieces.t.php' => 2,
		'accounting/financialYear/test/ClosingPrivateShare.t.php' => 6,
		'accounting/financialYear/test/ClosingRegister.t.php' => 1,
		'accounting/financialYear/test/ClosingSaleBreakdown.t.php' => 2,
		'accounting/financialYear/test/Reconciliation.t.php' => 2,
		'accounting/financialYear/test/Review.t.php' => 9,
		'accounting/financialYear/ui/ResultAllocation.u.php' => 1,
		'accounting/help/lib/Message.l.php' => 1,
		'accounting/invoicing/module/Event.e.php' => 1,
		'accounting/invoicing/ui/Event.u.php' => 1,
		'accounting/journal/api/Pattern_0_1beta.a.php' => 1,
		'accounting/journal/lib/Lettering.l.php' => 2,
		'accounting/journal/lib/Pattern.l.php' => 2,
		'accounting/journal/lib/PatternThirdParty.l.php' => 1,
		'accounting/journal/page/operations.p.php' => 1,
		'accounting/journal/test/PatternApi.t.php' => 1,
		'accounting/journal/test/SearchEmpty.t.php' => 1,
		'accounting/journal/ui/Pattern.u.php' => 1,
		'accounting/law/lib/Reference.l.php' => 1,
		'accounting/loan/lib/Schedule.l.php' => 1,
		'accounting/loan/page/realignment.p.php' => 1,
		'accounting/loan/test/ReadingFixture.t.php' => 1,
		'accounting/overview/test/SigAccounts.t.php' => 1,
		'accounting/overview/ui/Threshold.u.php' => 3,
		'accounting/preaccounting/lib/FecCheck.l.php' => 2,
		'accounting/preaccounting/lib/Import.l.php' => 1,
		'accounting/preaccounting/lib/SaleAccount.l.php' => 2,
		'accounting/preaccounting/test/CashInvoicing.t.php' => 1,
		'accounting/preaccounting/test/DumpDeposit.t.php' => 2,
		'accounting/preaccounting/test/DumpInvoicingIn.t.php' => 1,
		'accounting/preaccounting/test/DumpNoDoubleCount.t.php' => 1,
		'accounting/preaccounting/test/ProductAccount.t.php' => 2,
		'accounting/proof/lib/Asset.l.php' => 1,
		'accounting/proof/lib/Proof.l.php' => 1,
		'accounting/proof/lib/Suggestion.l.php' => 1,
		'accounting/proof/module/Folder.e.php' => 1,
		'accounting/proof/page/folder.p.php' => 2,
		'accounting/proof/page/index.p.php' => 3,
		'accounting/proof/page/mine.p.php' => 1,
		'accounting/proof/test/FolderBatch.t.php' => 1,
		'accounting/proof/test/WritingAccrual.t.php' => 1,
		'accounting/proof/test/WritingCreditNote.t.php' => 1,
		'accounting/proof/test/WritingJournal.t.php' => 2,
		'accounting/proof/ui/Proof.u.php' => 1,
		'accounting/taxReturn/lib/Control.l.php' => 3,
		'accounting/taxReturn/lib/FixedAsset.l.php' => 1,
		'accounting/taxReturn/lib/TaxReturn.l.php' => 4,
		'accounting/taxReturn/test/FixedAsset.t.php' => 6,
		'accounting/taxReturn/test/Form2033Entry.t.php' => 1,
		'accounting/taxReturn/test/Result.t.php' => 1,
		'accounting/taxReturn/ui/Control.u.php' => 1,
		'accounting/taxReturn/ui/Form2033Control.u.php' => 1,
		'accounting/town/test/Assets.t.php' => 1,
		'accounting/town/test/Field.t.php' => 5,
		'accounting/town/test/Places.t.php' => 1,
		'accounting/town/test/Result.t.php' => 1,
		'accounting/town/test/Scene.t.php' => 1,
		'accounting/town/test/Town.t.php' => 1,
		'accounting/training/lib/Farm.l.php' => 1,
		'accounting/vat/lib/Ca3_2025.l.php' => 1,
		'accounting/vat/lib/DeclarationProof.l.php' => 1,
		'accounting/vat/test/AnnualCivilYear.t.php' => 1,
		'accounting/vat/test/VatPendingAccount.t.php' => 1,
		'base/block/lib/BlockType.l.php' => 1,
		'base/block/test/OpenTypeFixture.php' => 2,
		'base/entry/lib/DateComplement.l.php' => 1,
		'base/entry/page/entry.p.php' => 2,
		'base/entry/test/CultivationResolve.t.php' => 1,
		'base/mail/ui/Contact.u.php' => 1,
		'base/product/lib/Product.l.php' => 1,
		'base/product/page/index.p.php' => 1,
		'base/product/page/product.p.php' => 2,
		'base/product/ui/Csv.u.php' => 3,
		'base/reference/lib/Phyto.l.php' => 1,
		'base/scene/test/Controls.t.php' => 1,
		'base/scene/test/UploadSkill.t.php' => 2,
		'base/structure/lib/Affiliation.l.php' => 2,
		'base/structure/lib/School.l.php' => 2,
		'base/structure/lib/Section.l.php' => 1,
		'base/structure/module/Section.e.php' => 1,
		'base/structure/test/CompareFarm.t.php' => 1,
		'base/structure/test/FeatureHr.t.php' => 1,
		'base/user/page/configure/avatarPng.p.php' => 1,
		'base/user/test/UserAvatarUpload.t.php' => 1,
		'commercialisation/amap/lib/Campaign.l.php' => 1,
		'commercialisation/amap/lib/Contract.l.php' => 1,
		'commercialisation/amap/lib/Membership.l.php' => 1,
		'commercialisation/amap/lib/MembershipRequest.l.php' => 2,
		'commercialisation/amap/lib/Subscription.l.php' => 1,
		'commercialisation/amap/lib/SubscriptionInvitation.l.php' => 1,
		'commercialisation/amap/module/MembershipRequest.e.php' => 2,
		'commercialisation/amap/page/contract.p.php' => 1,
		'commercialisation/amap/page/home.p.php' => 1,
		'commercialisation/amap/page/subscription.p.php' => 2,
		'commercialisation/amap/test/ContractContinuation.t.php' => 2,
		'commercialisation/amap/test/ContractRenewInvitation.t.php' => 1,
		'commercialisation/amap/test/ContractSettingsForm.t.php' => 1,
		'commercialisation/amap/test/SalePaymentPanel.t.php' => 1,
		'commercialisation/amap/ui/Alert.u.php' => 1,
		'commercialisation/amap/ui/Start.u.php' => 1,
		'commercialisation/catalog/module/Offer.e.php' => 1,
		'commercialisation/external/page/document.p.php' => 2,
		'commercialisation/external/test/ReadPlu.t.php' => 2,
		'commercialisation/local/test/Host.t.php' => 1,
		'commercialisation/local/test/Password.t.php' => 2,
		'commercialisation/quotation/lib/Result.l.php' => 1,
		'commercialisation/quotation/page/configure/review.p.php' => 1,
		'commercialisation/quotation/test/CollectPrice.t.php' => 4,
		'commercialisation/quotation/test/CommunityDepartment.t.php' => 1,
		'commercialisation/selling/lib/PriceProjection.l.php' => 1,
		'commercialisation/selling/lib/SaleIntention.l.php' => 3,
		'commercialisation/selling/module/Campaign.e.php' => 1,
		'commercialisation/selling/module/Item.e.php' => 1,
		'commercialisation/selling/page/configure/marketCalculation.p.php' => 1,
		'commercialisation/selling/page/market.p.php' => 1,
		'commercialisation/selling/test/Composition.t.php' => 1,
		'commercialisation/selling/test/CompositionProjection.t.php' => 1,
		'commercialisation/selling/test/MarketDeviceCustomer.t.php' => 1,
		'commercialisation/selling/test/MarketDeviceShellPage.t.php' => 3,
		'commercialisation/selling/test/SaleIntention.t.php' => 1,
		'commercialisation/selling/ui/Csv.u.php' => 4,
		'commercialisation/selling/ui/ExternalRegister.u.php' => 1,
		'commercialisation/shop/lib/Open.l.php' => 2,
		'commercialisation/shop/page/index.p.php' => 1,
		'commercialisation/shop/test/DateCollection.t.php' => 1,
		'commercialisation/shop/test/DateSalesPdf.t.php' => 1,
		'commercialisation/shop/test/Open.t.php' => 1,
		'connector/lawWatch/test/Legi.t.php' => 1,
		'framework/core/Cache.php' => 1,
		'framework/core/Module.php' => 2,
		'framework/core/ModuleAdministration.php' => 1,
		'framework/core/Page.php' => 1,
		'framework/core/Test.php' => 1,
		'framework/dev/lib/ApiDoc.l.php' => 1,
		'framework/dev/lib/Motion.l.php' => 2,
		'framework/dev/test/TransactionAborted.t.php' => 1,
		'framework/queue/page/cron/run.p.php' => 1,
		'framework/session/lib/Session.l.php' => 1,
		'framework/util/test/Pagination.t.php' => 1,
		'internal/aggregate/lib/CompositionSource.l.php' => 1,
		'internal/aggregate/lib/CultivationCropPlan.l.php' => 1,
		'internal/aggregate/test/CompositionSource.t.php' => 2,
		'internal/data/lib/CleanTestStructure.l.php' => 2,
		'internal/data/page/cleanTestStructure.p.php' => 3,
		'internal/security/lib/Osv.l.php' => 1,
		'internal/security/lib/ScanReview.l.php' => 1,
		'internal/security/lib/SoftwareWatch.l.php' => 2,
		'main/admin/lib/Statistic.l.php' => 3,
		'main/admin/lib/StatisticCohort.l.php' => 1,
		'main/admin/test/StatisticTool.t.php' => 1,
		'main/design/lib/Decor.l.php' => 1,
		'main/learning/lib/Share.l.php' => 1,
		'main/learning/page/admin/theme.p.php' => 3,
		'main/learning/page/attachment.p.php' => 1,
		'main/learning/page/course.p.php' => 1,
		'main/learning/page/lesson.p.php' => 1,
		'main/learning/page/question.p.php' => 1,
		'main/learning/test/EnrollmentRequest.t.php' => 2,
		'main/learning/test/Quiz.t.php' => 1,
		'main/learning/ui/Sheet.u.php' => 1,
		'production/aid/test/Coverage.t.php' => 2,
		'production/aid/test/Watch.t.php' => 1,
		'production/map/lib/Map.l.php' => 1,
		'production/map/lib/Onboarding.l.php' => 1,
		'production/map/lib/Pac.l.php' => 1,
		'production/map/lib/Relief.l.php' => 1,
		'production/map/page/decor.p.php' => 1,
		'production/map/test/DecorTiltRelief.t.php' => 2,
		'production/map/test/DecorUpload.t.php' => 1,
		'production/map/test/DecorUploadModeration.t.php' => 1,
		'production/map/test/DrawingDimensions.t.php' => 1,
		'production/map/test/DrawingUpdate.t.php' => 2,
		'production/map/test/Relief.t.php' => 2,
		'production/map/test/Season.t.php' => 3,
		'production/planning/lib/TaskSearch.l.php' => 1,
		'production/planning/page/taskDetail.p.php' => 1,
		'production/planning/page/taskWeek.p.php' => 1,
		'production/planning/page/taskYear.p.php' => 2,
		'production/planning/test/HarvestEntry.t.php' => 1,
		'production/planning/test/HarvestTimeGrid.t.php' => 1,
		'production/planning/test/TaskCreate.t.php' => 1,
		'production/plant/module/Plant.e.php' => 1,
		'production/plant/module/Variety.e.php' => 1,
		'production/plant/page/configure/variety/arbitrage.p.php' => 1,
		'production/plant/page/configure/variety/keywordSuggest.p.php' => 1,
		'production/plant/test/TagApi.t.php' => 1,
		'production/series/lib/Compare.l.php' => 1,
		'production/series/lib/Copy.l.php' => 2,
		'production/series/lib/Place.l.php' => 1,
		'production/series/page/copy.p.php' => 1,
		'production/series/page/gardenChairs.p.php' => 1,
		'production/series/page/place.p.php' => 1,
		'production/series/ui/Analyze.u.php' => 1,
		'production/series/ui/PlacePanel.u.php' => 1,
		'production/series/view/place.v.php' => 3,
		'production/toolbox/lib/Composition.l.php' => 1,
		'production/toolbox/lib/Maintenance.l.php' => 1,
		'production/toolbox/page/composition.p.php' => 4,
		'production/toolbox/test/CompositionPanel.t.php' => 3,
		'production/toolbox/test/CompositionReading.t.php' => 1,
		'production/toolbox/test/CompositionReference.t.php' => 1,
		'production/toolbox/test/CompositionSale.t.php' => 1,
		'production/toolbox/test/CompositionSpeciesPanel.t.php' => 3,
		'production/toolbox/test/CompositionSpeciesTab.t.php' => 2,
		'production/work/lib/Tool.l.php' => 1,
		'production/work/page/tool.p.php' => 2,
		'production/work/test/PhytoUsage.t.php' => 1,
	];
	const STRING_VARIABLE_CALL = [
		'framework/core/Function.php' => 1,
	];
	const EVAL = [
		'framework/core/Function.php' => 1,
		'framework/core/Route.php' => 1,
		'framework/dev/lib/Module.l.php' => 1,
		'framework/language/lib/Parser.l.php' => 1,
	];
	const EXECUTION = [
		'accounting/bank/test/StatementReadFixture.t.php' => 1,
		'accounting/company/page/configure/migrateFarm.p.php' => 2,
		'accounting/invoicing/lib/Facturx.l.php' => 2,
		'accounting/loan/test/ReadingFixture.t.php' => 1,
		'accounting/preaccounting/test/FecCheckCli.t.php' => 1,
		'accounting/proof/test/CompressPdf.t.php' => 1,
		'accounting/proof/test/EmailReceive.t.php' => 1,
		'accounting/proof/test/File.t.php' => 2,
		'accounting/proof/test/Proof.t.php' => 2,
		'base/block/test/BlockReach.t.php' => 1,
		// Le serveur SMTP de test, un processus PHP lancé en tableau, sans shell, sur 127.0.0.1 (SmtpTest::send()).
		'base/mail/test/Smtp.t.php' => 1,
		// ghostscript sous prlimit et timeout, sur les fichiers qui viennent de l'extérieur (GhostscriptLib::run()).
		'base/media/lib/Ghostscript.l.php' => 1,
		'base/media/lib/Svg.l.php' => 1,
		'base/scene/lib/Upload.l.php' => 2,
		// Le lancement de node par les tests qui éprouvent un script hors du navigateur, dans tous les packages, dont les appelants se retrouvent par `git grep -n "NodeTest::run("`.
		'base/scene/test/Node.t.php' => 1,
		'base/scene/test/Upload.t.php' => 2,
		'base/scene/test/UploadBuilding.t.php' => 1,
		'base/scene/test/UploadSkill.t.php' => 5,
		// git, gzip et tar sur le dépôt et les fichiers de la démonstration, puis ssh vers son serveur, en tableau, sans shell (DemoExportLib::launch() et send()).
		'base/structure/lib/DemoExport.l.php' => 2,
		// Les commandes de tar et de ssh jouées telles que DemoExportLib les compose, l'envoi sous verrou dans son processus, et git pour monter le dépôt jetable de deux commits où s'éprouve l'ascendance.
		'base/structure/test/DemoExport.t.php' => 4,
		'base/user/lib/UserAvatar.l.php' => 1,
		'commercialisation/amap/test/AmapFixture.t.php' => 1,
		'commercialisation/amap/test/ContractContinuation.t.php' => 1,
		'commercialisation/amap/test/ContractIngredientCreate.t.php' => 1,
		'commercialisation/amap/test/ContractRenewInvitation.t.php' => 1,
		'commercialisation/amap/test/RemindPayment.t.php' => 1,
		'commercialisation/selling/lib/MarketCalculation.l.php' => 1,
		'commercialisation/selling/test/MarketDeviceAtomic.t.php' => 1,
		'commercialisation/selling/test/MarketDeviceChargeLock.t.php' => 1,
		// Le second processus qui dispute le verrou de l'origine : PHP_BINARY et lime.php, le code passé est celui du test.
		'commercialisation/selling/test/MarketDeviceCorrectLock.t.php' => 1,
		// Le second processus qui livre le même événement Stripe pendant que le cas tient la vente : PHP_BINARY et lime.php, le code passé est celui du test.
		'commercialisation/shop/test/PaymentSucceededLock.t.php' => 1,
		'connector/edi/test/Receive.t.php' => 1,
		// Un processus neuf qui joue /api/oauth/token et /api/oauth/revoke, où rien n'a chargé league ni ServerLib : PHP_BINARY et lime.php, le code passé est celui du test.
		'framework/api/test/TokenRoute.t.php' => 1,
		'framework/core/Cache.php' => 1,
		'framework/core/Reflection/ReflectionPackage.php' => 1,
		// `node -` en tableau littéral, avec le seul PATH, le script par l'entrée standard : le helper des tests qui éprouvent du JS sous node (Test::evalNode())
		'framework/core/Test.php' => 1,
		'framework/dev/lib/Cron.l.php' => 1,
		'framework/dev/lib/ErrorPhp.l.php' => 1,
		'framework/dev/lib/Minify.l.php' => 1,
		'framework/dev/lib/Sentinel.l.php' => 5,
		'framework/dev/lib/System.l.php' => 1,
		'framework/dev/lib/TestJob.l.php' => 1,
		'framework/dev/lib/TestLock.l.php' => 1,
		// `python3 rouge.py` quand le dépôt le porte, sinon un fichier de test rejoué seul par PHP_BINARY et lime.php dans une copie de l'amont : en tableau, sans shell.
		'framework/dev/lib/TestUpstream.l.php' => 2,
		// Les étapes de dev/try, en tableau, sans shell : php -l, lime.php (dev/try:calls, dev/test, dev/module) ; TryLib::execute() est le seul lanceur, ses tests passent par lui.
		'framework/dev/lib/Try.l.php' => 1,
		'framework/dev/test/CacheFile.t.php' => 2,
		'framework/dev/test/CliFailure.t.php' => 2,
		'framework/dev/test/CliRefusal.t.php' => 1,
		'framework/dev/test/CliUncaughtException.t.php' => 1,
		'framework/dev/test/FileAction.t.php' => 1,
		'framework/dev/test/TestRunner.t.php' => 1,
		'framework/editor/test/PasteClean.t.php' => 1,
		'framework/language/lib/Csv.l.php' => 1,
		'framework/language/lib/Prepare.l.php' => 5,
		'framework/storage/lib/Buffer.l.php' => 1,
		'internal/data/lib/CleanTestStructure.l.php' => 2,
		// `/usr/bin/crontab -l` et `/usr/bin/crontab -` en tableau, sans shell, environnement vide, 5 s, 64 Ko, l'entrée par un tube : le constat que lit Mycelium et le jeu d'une étape crontab (CrontabLib::execute()).
		'internal/data/lib/Crontab.l.php' => 1,
		// lime.php relancé sans shell, en tableau littéral, pour jouer une étape de migration dans un processus à part (MigrationPlayLib::run()), et /bin/bash -c sur le bloc de getBlock() d'une étape secret que le bac à sable joue seul, sans entrée (MigrationPlayLib::runBlock()).
		'internal/data/lib/MigrationPlay.l.php' => 2,
		// data/migration, data/upgrade et mycelium/deploy lancés sans shell, PHP_BINARY et lime.php en tableau, pour lire leur dernière ligne et leur code de sortie.
		'internal/data/test/CommandEnd.t.php' => 1,
		// La commande data/upgrade lancée telle que l'appelant la lance, pour en lire le code de sortie : PHP_BINARY et lime.php, sans shell.
		'internal/data/test/Upgrade.t.php' => 1,
		// La copie de l'exécutant lancée par `pcntl_exec()` sous setsid, PHP_BINARY et chemin absolu, environnement explicite (DeployLib::launch()).
		'internal/mycelium/lib/Deploy.l.php' => 1,
		// git et lime.php en tableau, sans shell, chemins absolus, environnement explicite, sortie bornée (ExecutorLib::execute()).
		'internal/mycelium/lib/Executor.l.php' => 1,
		// Le dépôt de fixture et l'exécutant lancés tels que DeployLib les lance, en tableau, sans shell.
		'internal/mycelium/test/Executor.t.php' => 1,
		'internal/security/lib/Software.l.php' => 5,
		'main/learning/page/configure/tutorialImport.p.php' => 2,
		'main/learning/test/DateEnrollment.t.php' => 1,
		'main/learning/test/DatePublic.t.php' => 1,
		'main/main/lib/Backup.l.php' => 2,
		// node sous timeout, sur les deux scripts qui pilotent Chrome, nommés par une constante, chaque argument par escapeshellarg() (ChromeLib::run()).
		'main/main/lib/Chrome.l.php' => 1,
		'main/main/test/BackupDump.t.php' => 1,
		'main/main/test/BackupStorage.t.php' => 1,
		'main/main/test/CutOff.t.php' => 3,
		'main/main/test/Juiciness.t.php' => 1,
		'main/main/test/PdfMark.t.php' => 1,
		'main/website/lib/Domain.l.php' => 5,
		// Le script aid/configure/defaultEssai lancé à blanc dans son processus, qui ouvre et annule la transaction la plus extérieure.
		'production/aid/test/DefaultEssai.t.php' => 1,
		// Les processus qui disputent la file des dépôts sur leurs propres connexions, hors de la transaction du test : PHP_BINARY et lime.php -r, en dev seulement, le code passé est celui du test.
		'production/aid/test/DepositVerdicts.t.php' => 1,
		'production/map/test/Bubbles.t.php' => 1,
		'production/map/test/DecorResume.t.php' => 1,
		'production/map/test/ReliefCeiling.t.php' => 1,
		'production/map/test/ReliefToggle.t.php' => 1,
		'production/planning/test/HarvestFixture.t.php' => 1,
		'production/planning/test/TaskPressHead.t.php' => 1,
		'production/planning/test/TaskSelectGroup.t.php' => 1,
	];

	public function init() {

		foreach($this->getPhpTokens() as $file => $tokens) {

			$this->addFound('variableVariable', $file, $this->findVariableVariable($tokens));
			$this->addFound('dynamicMember', $file, $this->findDynamicMember($tokens));
			$this->addFound('callUserFunction', $file, $this->findFunction($tokens, self::CALL_USER_FUNCTIONS));
			$this->addFound('callableType', $file, $this->findCallableType($tokens));
			$this->addFound('stringCallback', $file, $this->findStringCallback($tokens));
			$this->addFound('stringVariableCall', $file, $this->findStringVariableCall($tokens));
			$this->addFound('extract', $file, $this->findFunction($tokens, ['extract', 'compact', 'create_function']));
			$this->addFound('eval', $file, $this->findEval($tokens));
			$this->addFound('execution', $file, array_merge($this->findFunction($tokens, self::EXECUTION_FUNCTIONS), $this->findBacktick($tokens)));

		}

	}

	/**
	 * Le nom d'une fonction appelée en `$i`, en minuscules et sans antislash de tête, ou NULL quand
	 * le jeton n'est pas un appel de fonction : une méthode, une déclaration, une instanciation.
	 */
	private static function getFunctionCall(array $tokens, int $i): ?string {

		if(
			in_array($tokens[$i][0], [T_STRING, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE or
			($tokens[$i + 1][0] ?? NULL) !== '(' or
			in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], TRUE)
		) {
			return NULL;
		}

		return strtolower(ltrim($tokens[$i][1], '\\'));

	}

	/**
	 * `$$nom` et `${…}` : une variable dont le nom se calcule.
	 *
	 * @return int[]
	 */
	private function findVariableVariable(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [$type, , $line]) {

			if(
				($type === '$' and in_array($tokens[$i + 1][0] ?? NULL, [T_VARIABLE, '{', '$'], TRUE)) or
				$type === T_DOLLAR_OPEN_CURLY_BRACES
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * `->$nom`, `->{…}`, `?->$nom` et `::$nom(` : une méthode ou une propriété d'objet dont le nom
	 * se calcule. `::$nom` sans parenthèse reste une propriété statique déclarée.
	 *
	 * @return int[]
	 */
	private function findDynamicMember(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [$type, , $line]) {

			$next = $tokens[$i + 1][0] ?? NULL;

			if(
				(in_array($type, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], TRUE) and in_array($next, [T_VARIABLE, '{'], TRUE)) or
				($type === T_DOUBLE_COLON and $next === T_VARIABLE and ($tokens[$i + 2][0] ?? NULL) === '(')
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * Les appels aux fonctions natives nommées.
	 *
	 * @param string[] $names
	 * @return int[]
	 */
	private function findFunction(array $tokens, array $names): array {

		$lines = [];

		foreach($tokens as $i => [, , $line]) {

			if(in_array(self::getFunctionCall($tokens, $i), $names, TRUE)) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * `callable` comme type : un paramètre, une propriété ou un retour, qui accepte une chaîne.
	 *
	 * @return int[]
	 */
	private function findCallableType(array $tokens): array {

		$lines = [];

		foreach($tokens as [$type, , $line]) {

			if($type === T_CALLABLE) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * Un rappel passé à une fonction de `CALLBACK_FUNCTIONS` sous forme de chaîne (`'intval'`,
	 * `'Classe::methode'`) ou de tableau (`[$this, 'methode']`), là où `intval(...)` ou une `\Closure`
	 * se lisent.
	 *
	 * @return int[]
	 */
	private function findStringCallback(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [, , $line]) {

			$function = self::getFunctionCall($tokens, $i);

			if($function === NULL or array_key_exists($function, self::CALLBACK_FUNCTIONS) === FALSE) {
				continue;
			}

			$first = $this->getArgumentStart($tokens, $i + 1, self::CALLBACK_FUNCTIONS[$function]);

			if($first === NULL) {
				continue;
			}

			$closing = in_array($tokens[$first][0], ['[', T_ARRAY], TRUE) ? SentinelLib::getClosing($tokens, $first + ($tokens[$first][0] === T_ARRAY ? 1 : 0)) : $first;

			if(
				($tokens[$first][0] === T_CONSTANT_ENCAPSED_STRING or in_array($tokens[$first][0], ['[', T_ARRAY], TRUE)) and
				in_array($tokens[$closing + 1][0] ?? NULL, [',', ')'], TRUE)
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * La position du premier jeton de l'argument `$position` de l'appel dont la parenthèse s'ouvre en
	 * `$opening`, ou NULL quand l'appel en a moins.
	 */
	private function getArgumentStart(array $tokens, int $opening, int $position): ?int {

		$closing = SentinelLib::getClosing($tokens, $opening);
		$argument = 0;
		$depth = 0;

		if($position === 0) {
			return ($opening + 1 < $closing) ? $opening + 1 : NULL;
		}

		for($j = $opening + 1; $j < $closing; $j++) {

			$type = $tokens[$j][0];

			if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$depth++;
			} else if(in_array($type, [')', ']', '}'], TRUE)) {
				$depth--;
			} else if($type === ',' and $depth === 0) {

				$argument++;

				if($argument === $position) {
					return ($j + 1 < $closing) ? $j + 1 : NULL;
				}

			}

		}

		return NULL;

	}

	/**
	 * `$nom(` quand la dernière affectation de `$nom` qui précède l'appel, dans sa portée, est une
	 * chaîne : la fonction appelée se lit dans une valeur, pas dans le texte de l'appel.
	 *
	 * La portée suit PHP : une fonction nommée repart de zéro, une closure ne reçoit que les
	 * variables de son `use`, une `fn` voit toute la portée qui l'entoure. Un défaut de paramètre
	 * compte comme une affectation, un paramètre typé sans défaut n'en est pas une.
	 *
	 * @return int[]
	 */
	private function findStringVariableCall(array $tokens): array {

		$scopes = [[]];
		$levels = [];
		$level = 0;
		$pending = NULL;
		$lines = [];

		foreach($tokens as $i => [$type, $text, $line]) {

			if($type === T_FUNCTION) {

				$next = ($tokens[$i + 1][0] === '&') ? $i + 2 : $i + 1;
				$pending = [];

				if($tokens[$next][0] !== T_STRING) {

					$closing = SentinelLib::getClosing($tokens, $next);

					if(($tokens[$closing + 1][0] ?? NULL) === T_USE) {

						$parent = $scopes[array_key_last($scopes)];

						for($j = $closing + 2; $j < SentinelLib::getClosing($tokens, $closing + 2); $j++) {
							if($tokens[$j][0] === T_VARIABLE and array_key_exists($tokens[$j][1], $parent)) {
								$pending[$tokens[$j][1]] = $parent[$tokens[$j][1]];
							}
						}

					}

				}

				continue;

			}

			if($type === ';' and $pending !== NULL) {
				$pending = NULL;
				continue;
			}

			if(in_array($type, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {

				$level++;

				if($pending !== NULL) {
					$scopes[] = $pending;
					$levels[] = $level;
					$pending = NULL;
				}

				continue;

			}

			if($type === '}') {

				if($levels !== [] and $levels[array_key_last($levels)] === $level) {
					array_pop($scopes);
					array_pop($levels);
				}

				$level--;
				continue;

			}

			if(
				$type !== T_VARIABLE or
				in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, '$'], TRUE)
			) {
				continue;
			}

			if($pending !== NULL) {
				$strings = &$pending;
			} else {
				$strings = &$scopes[array_key_last($scopes)];
			}

			$next = $tokens[$i + 1][0] ?? NULL;

			if($next === '=') {
				$strings[$text] = in_array($tokens[$i + 2][0] ?? NULL, [T_CONSTANT_ENCAPSED_STRING, '"'], TRUE);
			} else if(in_array($tokens[$i - 1][0] ?? NULL, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE], TRUE)) {
				$strings[$text] = FALSE;
			} else if($next === '(' and ($strings[$text] ?? FALSE)) {
				$lines[] = $line;
			}

			unset($strings);

		}

		return $lines;

	}

	/** @return int[] */
	private function findEval(array $tokens): array {

		$lines = [];

		foreach($tokens as $i => [$type, , $line]) {

			if(
				$type === T_EVAL and
				in_array($tokens[$i - 1][0] ?? NULL, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], TRUE) === FALSE
			) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * L'opérateur d'exécution, `` `commande` ``, qui vaut `shell_exec()`.
	 *
	 * @return int[]
	 */
	private function findBacktick(array $tokens): array {

		$lines = [];
		$open = FALSE;

		foreach($tokens as [$type, , $line]) {

			if($type === '`') {

				if($open === FALSE) {
					$lines[] = $line;
				}

				$open = ($open === FALSE);

			}

		}

		return $lines;

	}

	public function testDetectors(): void {

		$tokens = SentinelLib::getTokens(<<<'PHP'
			<?php
			$a = $$b;
			$c = $e->$d();
			$c = $e->{$d}();
			$c = $e?->$d;
			$c = A::$d();
			$c = A::$d;
			$c = $e->d();
			$f = call_user_func('g');
			function h(callable $i): void {}
			$j = is_callable($k);
			$l = array_map('intval', $m);
			$l = array_map(intval(...), $m);
			$l = array_filter($m, [$this, 'n']);
			$l = array_filter($m, fn($o) => $o > 0);
			$l = array_filter($m);
			$p = 'q';
			$r = $p();
			$p = fn() => 1;
			$t = $p();
			$p = 'q';
			function aa(\Closure $p) { return $p(); }
			function ab(string $p = 'q') { return $p(); }
			function ac($p) { return $p(); }
			$q = 'r'; $s = function() use ($q) { return $q(); }; $u = fn() => $q();
			extract($u);
			eval('$v = 1;');
			exec('w');
			$x = `y`;
			$e->exec('z');
			$l = array_map(['A', 'b'][0], $m);
			$e->eval('1');
			PHP);

		$this->assertEquals([2], $this->findVariableVariable($tokens), 'variableVariable');
		$this->assertEquals([3, 4, 5, 6], $this->findDynamicMember($tokens), 'dynamicMember');
		$this->assertEquals([9], $this->findFunction($tokens, self::CALL_USER_FUNCTIONS), 'callUserFunction');
		$this->assertEquals([10], $this->findCallableType($tokens), 'callableType');
		$this->assertEquals([12, 14], $this->findStringCallback($tokens), 'stringCallback');
		$this->assertEquals([18, 23, 25, 25], $this->findStringVariableCall($tokens), 'stringVariableCall');
		$this->assertEquals([26], $this->findFunction($tokens, ['extract', 'compact', 'create_function']), 'extract');
		$this->assertEquals([27], $this->findEval($tokens), 'eval');
		$this->assertEquals([28, 29], array_merge($this->findFunction($tokens, self::EXECUTION_FUNCTIONS), $this->findBacktick($tokens)), 'execution');

	}

	public function testVariableVariable(): void {
		$this->assertRatchet('variableVariable', self::VARIABLE_VARIABLE, '$$nom ou ${…}, à remplacer par un tableau à clés');
	}

	public function testDynamicMember(): void {
		$this->assertRatchet('dynamicMember', self::DYNAMIC_MEMBER, '->$nom, ->{…} ou ::$nom(), à remplacer par l\'appel nommé ou une \\Closure qui le fait');
	}

	public function testCallUserFunction(): void {
		$this->assertRatchet('callUserFunction', self::CALL_USER_FUNCTION, 'call_user_func(), à remplacer par $rappel(…) sur une \\Closure');
	}

	public function testCallableType(): void {
		$this->assertRatchet('callableType', self::CALLABLE_TYPE, 'callable comme type, à écrire \\Closure');
	}

	public function testStringCallback(): void {
		$this->assertRatchet('stringCallback', self::STRING_CALLBACK, 'rappel passé par chaîne ou tableau, à écrire intval(...), Classe::methode(...) ou fn() =>');
	}

	public function testStringVariableCall(): void {
		$this->assertRatchet('stringVariableCall', self::STRING_VARIABLE_CALL, '$nom() sur une chaîne, à écrire l\'appel par son nom');
	}

	public function testExtract(): void {
		$this->assertRatchet('extract', [], 'extract(), compact() ou create_function(), à remplacer par des variables nommées');
	}

	public function testEval(): void {
		$this->assertRatchet('eval', self::EVAL, 'eval()');
	}

	public function testExecution(): void {
		$this->assertRatchet('execution', self::EXECUTION, 'commande du système (exec, proc_open, shell_exec, system, passthru, popen, `…`), à déclarer dans EXECUTION, où chaque fichier dit par son chemin ce qu\'il lance ; un test qui joue du JS sous node passe par Test::evalNode() et n\'a rien à déclarer');
	}

}
?>
