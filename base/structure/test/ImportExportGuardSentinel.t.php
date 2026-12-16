<?php
namespace structure;

/**
 * Test-sentinelle : chaque import et chaque export de données déclare la garde qui le protège.
 *
 * Règle donnée par l'utilisateur le 2026-09-14 : « tous les imports et exports doivent être réglés
 * par canManage ». Deux décisions la bornent : les routes comptables gardent leurs gardes (un cabinet
 * tient la comptabilité sans administrer la structure), et les documents de travail (PDF imprimés
 * pour l'équipe) restent hors de la règle. Le critère qui sépare les deux se lit dans le code : un
 * fichier de données (`CsvAction`, `XlsxAction`, `DataAction` en `Action::CSV`, zip servi en `application/zip`) est un
 * export, un `PdfAction` n'en est pas un. Rien ne rappellera ce contrat à qui ajoutera un export
 * dans un autre package : ce test, si.
 *
 * Il lit chaque `*.p.php` du dépôt avec l'analyseur lexical de PHP et relève :
 * - toute route dont le gestionnaire lance un fichier de données (CSV ou tableur) ;
 * - toute route d'un `page/csv.p.php` ou d'un `page/import.p.php` ;
 * - toute route nommée `import*` ou `doImport*`.
 *
 * Les routes sont celles de `Page` et de `ModulePage` (`framework/core/Page.php`, `Module.php`),
 * `create`, `doCreate`, `update`, `doUpdate`, `quick`, `doUpdateProperties` et `doDelete` compris :
 * `ROUTES` dit pour chacune où se lisent son nom et ses gardes.
 *
 * La garde d'une route est lue à quatre endroits, parce qu'elle ne vit pas toujours dans son
 * gestionnaire : la paire `validate` / `addValidate` d'une route de `ModulePage`, nommée ou
 * positionnelle (ou sa paire par défaut quand aucune n'est passée), les appels `->validate('…')` et
 * `Structure::validateConnected('…')` du constructeur de page et du gestionnaire, et les appels
 * `->canXxx(…)` suivis de `?: throw`, ou de `=== FALSE` quand le `if` qui les porte lance aussitôt.
 * Chaque garde est rendue avec son **receveur** (`$data->e->canManage`, `$data->c->canDownload`) :
 * pour une boutique partagée, toute la question est de savoir quelle structure est pesée, et un
 * `canManage` déplacé vers une autre garderait le même nom.
 *
 * Trois écarts échouent en se nommant : une route relevée qui n'est pas déclarée, une garde déclarée
 * que la route ne porte plus, une déclaration dont la route a disparu.
 *
 * Limites :
 * - une garde écrite sous une autre forme (une condition composée, une garde déléguée à un Lib) n'est
 *   pas lue, et la route doit alors déclarer ce qui l'est ;
 * - le corps d'une méthode `canXxx()` n'est pas lu : la sentinelle voit que la route appelle
 *   `canDownloadCsv()`, pas que cette méthode pèse `canManage` ;
 * - le receveur est lu comme un texte, pas comme ce qu'il désigne : si l'affectation d'une variable
 *   receveuse change (`$eStructureDownload = …`), la garde lue reste la même ;
 * - une garde est lue où qu'elle soit dans le gestionnaire, y compris dans une branche qui ne s'exécute
 *   pas toujours : la sentinelle dit qu'elle est écrite, pas qu'elle protège tout le chemin ;
 * - une paire `validate` passée en closure (`quick()`) n'est pas lue et ne rend aucune garde, pas même
 *   celles d'`addValidate`, que le cadriciel ignore alors ;
 * - un nom de route calculé (variable) n'est pas relevé.
 *
 * Lancement : dev/test package=structure file=ImportExportGuardSentinel
 */
class ImportExportGuardSentinelTest extends \Test {

	/**
	 * Méthode de route => [position du nom, nom par défaut, position de `validate`, de `addValidate`,
	 * paire par défaut], d'après les signatures de `Page` et de `ModulePage`. Une position `NULL` dit
	 * que l'argument n'existe pas.
	 */
	const ROUTES = [
		'get' => [0, NULL, NULL, NULL, []],
		'post' => [0, NULL, NULL, NULL, []],
		'put' => [0, NULL, NULL, NULL, []],
		'patch' => [0, NULL, NULL, NULL, []],
		'delete' => [0, NULL, NULL, NULL, []],
		'options' => [0, NULL, NULL, NULL, []],
		'head' => [0, NULL, NULL, NULL, []],
		'http' => [0, NULL, NULL, NULL, []],
		'match' => [1, NULL, NULL, NULL, []],
		'remote' => [0, NULL, NULL, NULL, []],
		'read' => [0, NULL, 3, 4, ['canRead', 'acceptRead']],
		'write' => [0, NULL, 2, 3, ['canWrite', 'acceptWrite']],
		'writeCollection' => [0, NULL, 2, 3, ['canWrite', 'acceptWrite']],
		'create' => [3, 'create', 4, 5, ['canCreate', 'acceptCreate']],
		'doCreate' => [2, 'doCreate', 3, 4, ['canCreate', 'acceptCreate']],
		'update' => [3, 'update', 4, 5, ['canUpdate', 'acceptUpdate']],
		'doUpdate' => [2, 'doUpdate', 3, 4, ['canUpdate', 'acceptUpdate']],
		'quick' => [NULL, 'quick', 3, 4, ['canUpdate', 'acceptUpdate']],
		'doUpdateProperties' => [0, NULL, 3, 4, ['canUpdate', 'acceptUpdate']],
		'doUpdateCollectionProperties' => [0, NULL, 3, 4, ['canUpdate', 'acceptUpdate']],
		'doDelete' => [1, 'doDelete', 2, 3, ['canDelete', 'acceptDelete']],
	];

	/**
	 * Paramètres qui portent le nom de route quand il est passé nommé (`page:`, `pageList:`).
	 */
	const ROUTE_NAME_PARAMETERS = ['page', 'pageList'];

	const MANAGE = 'Règle canManage (IMPEX, 2026-09-14).';
	const ACCOUNTING = 'Garde comptable conservée (décision « Garder les gardes comptables », 2026-09-14).';
	const PERSONAL_DATA = 'canPersonalData est canManage() : même droit, pas repris (IMPEX).';

	/**
	 * Route (`fichier:route`) => [gardes attendues, avec leur receveur ; raison].
	 */
	const GUARDS = [

		'accounting/asset/page/csv.p.php:index' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],
		'accounting/asset/page/csv.p.php:importAssets' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],
		'accounting/asset/page/csv.p.php:doImportAssets' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],
		'accounting/asset/page/csv.p.php:doCreateAssets' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],
		'accounting/bank/page/import.p.php:/banque/imports' => [['\structure\Structure::getConnected()->canManageAccounting'], self::ACCOUNTING],
		'accounting/bank/page/import.p.php:/banque/imports:import' => [['$data->eStructure->canObserveAccounting'], self::ACCOUNTING.' Écran seul, l\'écriture est doImport.'],
		'accounting/bank/page/import.p.php:/banque/imports:doImport' => [['\structure\Structure::getConnected()->canManageAccounting'], self::ACCOUNTING],
		'accounting/bank/page/import.p.php:update' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING.' Choix du compte d\'un relevé importé.'],
		'accounting/bank/page/import.p.php:doUpdateAccount' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING.' Sa paire positionnelle remplace canUpdate : le constructeur porte seul le droit.'],
		'accounting/bank/page/import.p.php:pdf' => [['$data->eStructure->canManageAccounting', '$data->e->canRead', '$data->e->acceptRead'], self::ACCOUNTING.' Relit le relevé PDF déposé, qui n\'est pas un export de données.'],
		'accounting/bank/page/import.p.php:doDelete' => [['$data->eStructure->canManageAccounting', '$data->e->canDelete', '$data->e->acceptDelete', '$data->e->acceptDeleteStatement'], self::ACCOUNTING.' Suppression d\'un relevé PDF, refusé ou dont aucune opération n\'est rapprochée ni en écriture.'],
		'accounting/bank/page/import.p.php:pending' => [['$data->eStructure->canManageAccounting', '$data->e->canRead', '$data->e->acceptRead', '$data->e->acceptPending'], self::ACCOUNTING.' Panneau des mouvements en attente d\'un relevé, qui n\'est pas un export de données.'],
		'accounting/bank/page/import.p.php:doImportPending' => [['$data->eStructure->canManageAccounting', '$data->e->canWrite', '$data->e->acceptWrite', '$data->e->acceptPending'], self::ACCOUNTING.' Importe un mouvement en attente d\'un relevé déjà lu.'],
		'accounting/bank/page/import.p.php:doIgnorePending' => [['$data->eStructure->canManageAccounting', '$data->e->canWrite', '$data->e->acceptWrite', '$data->e->acceptPending'], self::ACCOUNTING.' Ignore un mouvement en attente d\'un relevé déjà lu.'],
		'accounting/bank/page/import.p.php:/banque/imports:reading' => [['$data->eStructure->canObserveAccounting', '$data->e->canRead', '$data->e->acceptRead', '\structure\Structure::getConnected()->canManageAccounting'], self::ACCOUNTING.' Rend les cartes des relevés tout juste déposés, qui ne sont pas un export de données.'],
		'accounting/cash/page/archives.p.php:get' => [['$data->eStructure->canObserveAccounting'], self::ACCOUNTING],
		'accounting/cash/page/csv.p.php:exportCashes' => [['$eStructure->canPersonalData'], self::PERSONAL_DATA],
		'accounting/cash/page/register.p.php:doImportAndClose' => [['$data->e->canUpdate'], self::ACCOUNTING.' Register::canUpdate() retombe sur canWrite(), qui est canManageAccounting().'],
		'accounting/cash/page/suggestion.p.php:doImport' => [['$data->e->canWrite'], self::ACCOUNTING.' Register::canWrite() est canManageAccounting().'],
		'accounting/cash/page/suggestion.p.php:doImportByMethod' => [['$data->e->canWrite'], self::ACCOUNTING.' Register::canWrite() est canManageAccounting().'],
		'accounting/company/page/configuration.p.php:downloadArchive' => [['$data->e->canManageAccounting'], self::ACCOUNTING.' Archive des exercices remise avant la remise à zéro de la comptabilité.'],
		'accounting/financialYear/page/archives.p.php:get' => [['$data->eStructure->canAnalyzeAccounting'], self::ACCOUNTING],
		'accounting/financialYear/page/fec.p.php:import' => [['$data->eStructure->canObserveAccounting'], self::ACCOUNTING.' Écran seul, les écritures sont gardées par Import::canWrite().'],
		'accounting/financialYear/page/fec.p.php:doImport' => [['$data->eStructure->canObserveAccounting', '$data->eStructure->canManageAccounting'], self::ACCOUNTING.' Le constructeur de page pèse la lecture, la route l\'écriture du lot.'],
		'accounting/financialYear/page/fec.p.php:downloadCsv' => [['$data->eStructure->canAnalyzeAccounting'], self::ACCOUNTING],
		'accounting/invoicing/page/csv.p.php:exportInvoicings' => [['$data->eStructure->canPersonalData'], self::PERSONAL_DATA],
		'accounting/journal/page/cashReceiptsBook.p.php:downloadXlsx' => [['$data->eStructure->canAccounting'], self::ACCOUNTING.' Le livre des recettes en tableur, sous le droit de son écran au livre journal.'],
		'accounting/journal/page/cashReceiptsBook.p.php:downloadGeneralXlsx' => [['$data->eStructure->canAccounting'], self::ACCOUNTING.' Les écritures de l\'onglet Général du livre des recettes en tableur, sous le droit de leur écran au livre journal.'],
		'accounting/preaccounting/page/bank.p.php:doImport' => [['$data->eStructure[\'eFinancialYear\']->acceptAccountingWrite', '$data->eStructure->canManageAccounting'], self::ACCOUNTING.' Importe les opérations bancaires que l\'historique attribue.'],
		'accounting/preaccounting/page/import.p.php:/@/import/importer' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING.' Écran seul, l\'import est doImportMonth.'],
		'accounting/preaccounting/page/index.p.php:fec' => [['\structure\Structure::getConnected()->canManageAccounting'], self::ACCOUNTING],
		'accounting/preaccounting/page/purchase.p.php:doImport' => [['\structure\Structure::getConnected()->canManageAccounting'], self::ACCOUNTING],
		'accounting/preaccounting/page/sale.p.php:doImport' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],
		'accounting/preaccounting/page/sale.p.php:doImportMonth' => [['$data->eStructure->canManageAccounting', '$data->eStructure[\'eFinancialYear\']->acceptAccountingWrite'], self::ACCOUNTING.' Importe le mois choisi sur la synthèse.'],
		'accounting/proof/page/index.p.php:/@/justificatifs:zip' => [['$data->eStructure->canProof'], self::ACCOUNTING.' Structure::canProof() pèse canObserveAccounting().'],
		'accounting/thirdParty/page/csv.p.php:importThirdParties' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],
		'accounting/thirdParty/page/csv.p.php:doImportThirdParties' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],
		'accounting/thirdParty/page/csv.p.php:doCreateThirdParties' => [['$data->eStructure->canManageAccounting'], self::ACCOUNTING],

		'base/hr/page/recap.p.php:export' => [['\\structure\\StructureLib::load($data,parameterName:\'id\')->acceptHr', '\\structure\\StructureLib::load($data,parameterName:\'id\')->canManage'], self::MANAGE.' Récapitulatif du mois pour la paie, garde du constructeur de la page, que partagent l\'écran et le panneau d\'une personne.'],
		'base/structure/page/structure.p.php:import' => [['$data->e->canManage'], self::MANAGE.' Écran d\'entrée des imports.'],

		'commercialisation/amap/page/csv.p.php:exportCustomers' => [['$data->e->canPersonalData', '$data->e->isAmap'], self::PERSONAL_DATA],
		'commercialisation/amap/page/csv.p.php:exportBalance' => [['$data->e->canPersonalData', '$data->e->isAmap'], self::PERSONAL_DATA.' Bilan par adhérent, lot J3.'],
		'commercialisation/amap/page/csv.p.php:exportDeliveries' => [['$data->e->canPersonalData', '$data->e->isAmap'], self::PERSONAL_DATA.' Livraisons du mois, lot J3.'],
		'commercialisation/amap/page/csv.p.php:period' => [['$data->e->canPersonalData', '$data->e->isAmap'], self::PERSONAL_DATA.' Panneau des bornes du bilan d\'une période, chantier sans saison, lot 3.'],
		'commercialisation/amap/page/csv.p.php:exportPeriod' => [['$data->e->canPersonalData', '$data->e->isAmap'], self::PERSONAL_DATA.' Bilan d\'une période, chantier sans saison, lot 3.'],
		'commercialisation/amap/page/contract.p.php:exportBalance' => [['$data->e->canExportBalance'], self::PERSONAL_DATA.' Bilan d\'un contrat soldé, côté ferme ou collectif : `Contract::canExportBalance()` demande canPersonalData() à l\'une des deux structures, lot G9-29 T4.'],
		'commercialisation/pass/page/delivery.p.php:csv' => [['$data->eStructure->canPersonalData'], self::PERSONAL_DATA.' Livraisons d\'une date d\'abonnement, lot S1-r.'],
		'base/note/page/csv.p.php:export' => [['$data->e->canRead', '$data->e->acceptRead', '$data->e->canManage'], self::MANAGE.' Les notes de la structure, ouvertes hors de l\'offre qui porte les notes (lot L170).'],
		'base/product/page/csv.p.php:exportProducts' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'base/product/page/csv.p.php:importProducts' => [['$data->e->canManage'], self::MANAGE],
		'base/product/page/csv.p.php:doImportProducts' => [['$data->e->canManage'], self::MANAGE],
		'base/product/page/csv.p.php:doCreateProducts' => [['$data->e->canManage'], self::MANAGE],
		'commercialisation/external/page/document.p.php:import' => [['$data->eStructure->canSelling', '$data->e->canWrite', '$data->e->acceptImportAlone'], 'Import d\'un document de vente d\'un autre logiciel : le droit d\'écrire les ventes (Document::canWrite() est canWriteSelling()), pas canManage. Écran seul, la vente s\'écrit par doImport.'],
		'commercialisation/external/page/document.p.php:doImport' => [['$data->eStructure->canSelling', '$data->e->canWrite', '$data->e->acceptImportAlone'], 'Import d\'un document de vente d\'un autre logiciel : le droit d\'écrire les ventes (Document::canWrite() est canWriteSelling()), comme « Nouvelle vente », pas canManage.'],
		'commercialisation/external/page/document.p.php:importSheet' => [['$data->eStructure->canSelling', '$data->e->canWrite', '$data->e->acceptUpdateSheet'], 'Pesée de l\'import d\'une feuille AmapJ par adhérent : le droit d\'écrire les ventes, comme import. Écran seul, les ventes s\'écrivent par doImportSheet.'],
		'commercialisation/external/page/document.p.php:doImportSheet' => [['$data->eStructure->canSelling', '$data->e->canWrite', '$data->e->acceptUpdateSheet'], 'Import d\'une feuille AmapJ en une vente par adhérent : le droit d\'écrire les ventes, comme doImport, pas canManage.'],
		'commercialisation/quotation/page/community.p.php:/groupe/{id}/releves-de-prix/collecte/{collect}/tableur' => [['$data->eStructure->acceptGroupQuotationSetting', '$data->e->canRead', '$data->e->acceptRead', '$data->eStructure->canManage', '$data->eCollect->acceptPrices'], self::MANAGE.' Les prix figés d\'une collecte terminée, extrêmes sans écrêtage compris, que seul l\'administrateur du réseau lit (lot L4b-resultats).'],
		'commercialisation/quotation/page/community.p.php:/groupe/{id}/releves-de-prix/collecte/{collect}/fermes/tableur' => [['$data->eStructure->acceptGroupQuotationSetting', '$data->e->canRead', '$data->e->acceptRead', '$data->eStructure->canManage'], self::MANAGE.' Les fermes visées par une collecte, avec leur adresse e-mail, donnée personnelle, et leur réponse, sans aucun prix : réservé à qui administre le réseau, comme la section Fermes de l\'écran (lot L10e).'],
		'commercialisation/selling/page/archives.p.php:get' => [['$data->e->canRead'], 'Archive::canRead() est canManage().'],
		'commercialisation/selling/page/invoice.p.php:downloadCollection' => [['$data->c->canRead', '$data->c->acceptDownload'], 'Les PDF des factures cochées, que le bouton PDF de chaque ligne rend déjà sous le même droit : Invoice::canRead() est canSelling() ou canAccounting().'],
		'commercialisation/selling/page/csv.p.php:exportInvoices' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'commercialisation/selling/page/csv.p.php:exportSales' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'commercialisation/selling/page/csv.p.php:exportItems' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'commercialisation/selling/page/csv.p.php:exportCustomers' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'commercialisation/selling/page/csv.p.php:importPrices' => [['$data->e->canManage'], self::MANAGE],
		'commercialisation/selling/page/csv.p.php:doImportPrices' => [['$data->e->canManage'], self::MANAGE],
		'commercialisation/selling/page/csv.p.php:doCreatePrices' => [['$data->e->canManage'], self::MANAGE],
		'commercialisation/selling/page/csv.p.php:importCustomers' => [['$data->e->canManage'], self::MANAGE.' Import des clients, lot D1.'],
		'commercialisation/selling/page/csv.p.php:doImportCustomers' => [['$data->e->canManage'], self::MANAGE.' Import des clients, lot D1.'],
		'commercialisation/selling/page/csv.p.php:doCreateCustomers' => [['$data->e->canManage'], self::MANAGE.' Import des clients, lot D1.'],
		'commercialisation/selling/page/sale.p.php:downloadCsvCollection' => [['$data->c->canRead', '$data->c->canDownload'], self::MANAGE.' Pesé vente par vente : le lot d\'une boutique partagée mêle plusieurs producteurs, Sale::canDownload() suit les deux branches de canRead().'],
		'commercialisation/shop/page/date.p.php:downloadCsv' => [['$data->e->canDownload', '$data->e->canDownloadCsv'], self::MANAGE.' Même règle que Sale::canDownload() : la structure qui télécharge, ou celle de la boutique si elle est partagée. Elle vit dans shop\\Date::canDownloadCsv(), que le menu de Date.u.php lit aussi (test : shop/DateDownloadCsv).'],


		'main/learning/page/progress.p.php:export' => [['$data->eCourse->canUpdate', '$data->eCourse->acceptTrack', '$data->eStructure->canManage'], self::MANAGE.' Suivi des stagiaires d\'une formation de groupe : l\'équipe du groupe lit le tableau, seul son administrateur l\'exporte (arbitrage du 21/09, lot L3e).'],
		'main/learning/page/progress.p.php:exportDetail' => [['$data->eCourse->canUpdate', '$data->eCourse->acceptTrack', '$data->eStructure->canManage'], self::MANAGE.' Détail par leçon du suivi des stagiaires : les mêmes données que le tableau (progress.p.php:export), leçon par leçon avec leurs dates, donc la même garde, seul l\'administrateur du groupe ou de la ferme l\'exporte (lot L12b).'],
		'main/learning/page/survey.p.php:export' => [['\\learning\\CourseLib::getById(INPUT(\'id\'))->acceptSurvey'], 'Réponses au questionnaire de satisfaction d\'une formation de réseau (questionnaire de satisfaction, bout 4) : la page ne garde que les dates que Date::canReadSurvey() ouvre, sinon NotAllowedAction, donc l\'équipe qui écrit la formation exporte toutes ses dates et l\'encadrant les siennes. Seules les dates d\'au moins Date::SURVEY_RESULTS_MIN réponses y entrent, aucune réponse ne nomme la personne, et la liste des inscrits ne coche qui a répondu qu\'à la clôture (Date::acceptReadSurveyAnswered(), décidé le 2026-12-03).'],
		'main/learning/page/community.p.php:exportSurveys' => [['\\structure\\StructureLib::getById(INPUT(\'id\'))->canRead', '$data->eStructure->acceptLearning', '$data->eStructure->isNetwork'], 'Tableau des questionnaires de satisfaction d\'un réseau (bout 4) : le prélude exige le rôle learning FULL du réseau, et l\'export rend les chiffres du tableau, une ligne par formation, sans aucune réponse. Les dates sous Date::SURVEY_RESULTS_MIN réponses n\'y comptent pas, envois compris, et la liste des inscrits ne coche qui a répondu qu\'à la clôture (décidé le 2026-12-03).'],
		'main/learning/page/dateEnrollment.p.php:export' => [['\\learning\\DateLib::getById(INPUT(\'id\'))->canRun', '\\learning\\DateLib::getById(INPUT(\'id\'))->acceptWrite'], 'Inscrits à une date d\'une formation de réseau : l\'équipe qui écrit la formation lit la liste et l\'exporte (lot L10b), et l\'encadrant de la formation aussi, pour tenir la date (Date::canRun(), arbitrage du chantier rôles des encadrants, lot L4). Le suivi des stagiaires (progress.p.php:export) exige en plus l\'administrateur du groupe.'],


		'production/map/page/csv.p.php:exportPlan' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'production/plant/page/csv.p.php:exportForecast' => [['$data->eStructure->canManage'], self::MANAGE.' Le prévisionnel financier d\'une saison ; son PDF, document de travail, reste au droit de l\'écran (lot L6-export).'],
		'production/plant/page/csv.p.php:exportForecastXlsx' => [['$data->eStructure->canManage'], self::MANAGE.' Le même tableau en tableur, avec les totaux de la saison (lot L6-export).'],
		'production/series/page/copy.p.php:csv' => [['$data->eStructureSource->canExportProductionByCommunity'], 'Export vers un groupe : la personne qui copie est membre du groupe, le consentement est shareProductionExport.'],
		'production/series/page/csv.p.php:exportTimesheet' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'production/series/page/csv.p.php:exportTasks' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'production/series/page/csv.p.php:exportHarvests' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'production/series/page/csv.p.php:exportCultivations' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'production/series/page/csv.p.php:exportSeedling' => [['$data->e->canManage'], self::MANAGE],
		'production/series/page/csv.p.php:exportSoil' => [['$data->e->canPersonalData'], self::PERSONAL_DATA],
		'production/series/page/csv.p.php:importCultivations' => [['$data->e->canManage'], self::MANAGE],
		'production/series/page/csv.p.php:doImportCultivations' => [['$data->e->canManage'], self::MANAGE],
		'production/series/page/csv.p.php:doCreateCultivations' => [['$data->e->canManage'], self::MANAGE],
		'production/toolbox/page/equipment.p.php:exportCsv' => [['$data->e->canRead', '$data->eStructure->canManage'], self::MANAGE.' La garde de l\'élément (canRead) précède celle de l\'export.'],
		'production/toolbox/page/gauge.p.php:import' => [['$data->e->canManage', '$data->e->acceptUpdate'], self::MANAGE.' Un pluviomètre supprimé ne reçoit plus de relevés.'],
		'production/toolbox/page/gauge.p.php:doImport' => [['$data->e->canManage', '$data->e->acceptUpdate'], self::MANAGE.' Un pluviomètre supprimé ne reçoit plus de relevés.'],
		'production/toolbox/page/rain.p.php:exportCsv' => [['$data->eStructure->canWrite', '$data->eStructure->canManage'], self::MANAGE.' La garde de l\'écran (canWrite) précède celle de l\'export.'],
		'production/toolbox/page/treatment.p.php:exportCsv' => [['$data->eStructure->canWrite', '$data->eStructure->canManage'], self::MANAGE.' La garde de l\'écran (canWrite) précède celle de l\'export.'],
		'production/toolbox/page/waterReading.p.php:exportCsv' => [['$data->eStructure->canWrite', '$data->eStructure->canManage'], self::MANAGE.' La garde de l\'écran (canWrite) précède celle de l\'export.'],

	];

	/**
	 * @var array<string, array<string[]>> route => gardes lues, une entrée par déclaration de la route
	 */
	private array $found = [];

	public function init(): void {

		foreach(\dev\SentinelLib::getFiles('.p.php') as $file => $path) {

			foreach(self::scan(file_get_contents($path)) as [$route, $csv, $guards]) {

				if(self::isInventoried($file, $route, $csv)) {
					$this->found[$file.':'.$route][] = $guards;
				}

			}

		}

	}

	public function testScannerReadsGuards(): void {

		$code = <<<'PHP'
<?php
new \shop\DatePage(function($data) {
	\structure\StructureLib::load($data);
	$data->eStructure->validate('canObserveAccounting');
})
	->read('defaultPair', function($data) {
		\structure\Structure::validateConnected('canManageAccounting');
	})
	->read('replaced', function($data) {
		$data->e->canDownload($eStructure) ?: throw new NotAllowedAction();
		$eStructureDownload = $eStructure->empty() ? $data->e['structure'] : $eStructure;
		$eStructureDownload->validate('canManage');
	}, validate: ['canManage', 'acceptImportExport'])
	->write('added', function($data) {
		if($data->eStructureSource->canExportProductionByCommunity($data->eStructureCommunity) === FALSE) {
			throw new NotAllowedAction();
		}
	}, addValidate: ['canManage']);
?>
PHP;

		$routes = [];
		foreach(self::scan($code) as [$route, $csv, $guards]) {
			$routes[$route] = $guards;
		}

		$this->assertEquals([
			'defaultPair' => ['$data->eStructure->canObserveAccounting', '$data->e->canRead', '$data->e->acceptRead', '\structure\Structure::getConnected()->canManageAccounting'],
			'replaced' => ['$data->eStructure->canObserveAccounting', '$data->e->canManage', '$data->e->acceptImportExport', '$data->e->canDownload', '$eStructureDownload->canManage'],
			'added' => ['$data->eStructure->canObserveAccounting', '$data->e->canWrite', '$data->e->acceptWrite', '$data->e->canManage', '$data->eStructureSource->canExportProductionByCommunity'],
		], $routes);

	}

	public function testScannerReadsModulePageRoutes(): void {

		$code = <<<'PHP'
<?php
new \bank\ImportPage()
	->create(fn($data) => throw new ViewAction($data))
	->doCreate(fn($data) => throw new ReloadAction(), page: 'doImportFile', addValidate: ['canManage'])
	->update(fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateAccount'])
	->doUpdateProperties('doUpdateAccount', ['account'], fn($data) => throw new ReloadAction(), ['acceptUpdateAccount'])
	->quick(['name'])
	->doUpdateCollectionProperties('doImportCollection', ['status'], fn($data) => throw new ReloadAction())
	->doDelete(function($data) {
		if($data->e->canManage() === FALSE) {
			$data->refused = TRUE;
		}
		if($data->e->canRemove() === FALSE) {
			throw new NotAllowedAction();
		}
	});
?>
PHP;

		$routes = [];
		foreach(self::scan($code) as [$route, $csv, $guards]) {
			$routes[$route] = $guards;
		}

		$this->assertEquals([
			'create' => ['$data->e->canCreate', '$data->e->acceptCreate'],
			'doImportFile' => ['$data->e->canCreate', '$data->e->acceptCreate', '$data->e->canManage'],
			'update' => ['$data->e->canUpdate', '$data->e->acceptUpdate', '$data->e->acceptUpdateAccount'],
			'doUpdateAccount' => ['$data->e->acceptUpdateAccount'],
			'quick' => ['$data->e->canUpdate', '$data->e->acceptUpdate'],
			'doImportCollection' => ['$data->c->canUpdate', '$data->c->acceptUpdate'],
			'doDelete' => ['$data->e->canDelete', '$data->e->acceptDelete', '$data->e->canRemove'],
		], $routes);

		$quick = self::scan('<?php new \\bank\\ImportPage()->quick(["name"], validate: fn($e) => $e->canName("comptable"), addValidate: ["canManage"]); ?>');

		$this->assertEquals([['quick', FALSE, []]], $quick);

	}

	public function testScannerFindsCsv(): void {

		$code = <<<'PHP'
<?php
new Page()
	->get('csv', fn($data) => throw new CsvAction([], 'a.csv'))
	->get('data', function($data) {
		throw new DataAction($data->e['csv'], Action::CSV, 'archive.csv');
	})
	->get('txt', function($data) {
		throw new DataAction($fecData, 'text/plain', 'fec.txt');
	})
	->get('pdf', fn($data) => throw new PdfAction($content, 'a.pdf'))
	->get('xlsx', fn($data) => throw new \XlsxAction([], 'a.xlsx'))
	->match(['get', 'post'], 'matched', fn($data) => throw new \CsvAction([], 'b.csv'));
?>
PHP;

		$routes = [];
		foreach(self::scan($code) as [$route, $csv, $guards]) {
			$routes[$route] = $csv;
		}

		$this->assertEquals(['csv' => TRUE, 'data' => TRUE, 'txt' => FALSE, 'pdf' => FALSE, 'xlsx' => TRUE, 'matched' => TRUE], $routes);

		$this->assertTrue(self::isInventoried('production/series/page/series.p.php', 'txt', TRUE));
		$this->assertTrue(self::isInventoried('commercialisation/selling/page/csv.p.php', 'anything', FALSE));
		$this->assertTrue(self::isInventoried('accounting/bank/page/bank.p.php', '/banque/imports:doImport', FALSE));
		$this->assertFalse(self::isInventoried('production/series/page/series.p.php', 'downloadSeedling', FALSE));

	}

	public function testEveryRouteIsDeclared(): void {

		$undeclared = [];

		foreach($this->found as $key => $occurrences) {

			if(array_key_exists($key, self::GUARDS) === FALSE) {
				$undeclared[] = $key.' ['.implode(', ', array_merge(...$occurrences)).']';
			}

		}

		$this->assertEquals([], $undeclared, 'import ou export sans déclaration de garde, à déclarer avec sa raison : '.implode(' · ', $undeclared));

	}

	public function testDeclaredGuardsAreRead(): void {

		$lost = [];

		foreach(self::GUARDS as $key => [$guards, $reason]) {

			foreach($this->found[$key] ?? [] as $guardsFound) {

				$missing = array_diff($guards, $guardsFound);

				if($missing !== []) {
					$lost[] = $key.' ne porte plus '.implode(', ', $missing).' (lu : '.implode(', ', $guardsFound).')';
				}

			}

		}

		$this->assertEquals([], $lost, 'garde déclarée absente de la route : '.implode(' · ', $lost));

	}

	public function testNoStaleDeclaration(): void {

		$stale = array_keys(array_diff_key(self::GUARDS, $this->found));

		$this->assertEquals([], $stale, 'déclarations qui ne correspondent plus à aucune route : '.implode(', ', $stale));

	}

	public static function isInventoried(string $file, string $route, bool $csv): bool {

		$segment = str_contains($route, ':') ? substr($route, strrpos($route, ':') + 1) : $route;

		return (
			$csv or
			in_array(basename($file), ['csv.p.php', 'import.p.php'], TRUE) or
			preg_match('/^(do)?import/i', $segment) === 1
		);

	}

	/**
	 * Les routes d'un fichier de page, avec ce qu'elles rendent et les gardes lues.
	 *
	 * @return array<array{string, bool, string[]}> [route, lance un CSV, gardes]
	 */
	public static function scan(string $code): array {

		$tokens = \dev\SentinelLib::getTokens($code);
		$count = count($tokens);
		$routes = [];

		for($i = 0; $i < $count; $i++) {

			if(
				$tokens[$i][0] !== T_NEW or
				in_array($tokens[$i + 1][0] ?? NULL, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE) === FALSE or
				str_ends_with($tokens[$i + 1][1], 'Page') === FALSE or
				($tokens[$i + 2][1] ?? NULL) !== '('
			) {
				continue;
			}

			// Le constructeur de page porte le bloc commun à toutes ses routes
			$close = \dev\SentinelLib::getClosing($tokens, $i + 2);
			$guardsPage = self::getGuards($tokens, $i + 3, $close);

			$j = $close + 1;

			while(
				($tokens[$j][0] ?? NULL) === T_OBJECT_OPERATOR and
				($tokens[$j + 2][1] ?? NULL) === '('
			) {

				$method = $tokens[$j + 1][1];
				$close = \dev\SentinelLib::getClosing($tokens, $j + 2);

				if(array_key_exists($method, self::ROUTES)) {
					foreach(self::readRoute($tokens, $method, $j + 3, $close) as [$route, $csv, $guards]) {
						$routes[] = [$route, $csv, array_values(array_unique(array_merge($guardsPage, $guards)))];
					}
				}

				$j = $close + 1;

			}

			$i = $j - 1;

		}

		return $routes;

	}

	private static function readRoute(array $tokens, string $method, int $start, int $end): array {

		$positional = [];
		$named = [];

		foreach(self::splitArguments($tokens, $start, $end) as [$from, $to]) {

			if(
				$tokens[$from][0] === T_STRING and
				($tokens[$from + 1][1] ?? NULL) === ':' and
				$from + 1 < $to
			) {
				$named[$tokens[$from][1]] = [$from + 2, $to];
			} else {
				$positional[] = [$from, $to];
			}

		}

		[$namePosition, $nameDefault, $validatePosition, $addValidatePosition, $guardsDefault] = self::ROUTES[$method];

		$names = [];

		foreach(self::ROUTE_NAME_PARAMETERS as $parameter) {
			if(isset($named[$parameter])) {
				$names = array_merge($names, self::getStrings($tokens, ...$named[$parameter]));
			}
		}

		if(
			$names === [] and
			$namePosition !== NULL and
			isset($positional[$namePosition])
		) {
			$names = self::getStrings($tokens, ...$positional[$namePosition]);
		}

		if($names === [] and $nameDefault !== NULL) {
			$names = [$nameDefault];
		}

		if($names === []) {
			return [];
		}

		$guards = [];

		// `validate` remplace la paire par défaut de ModulePage, `addValidate` s'y ajoute (framework/core/Module.php)
		if($validatePosition !== NULL) {

			$validate = $named['validate'] ?? $positional[$validatePosition] ?? NULL;
			$addValidate = $named['addValidate'] ?? $positional[$addValidatePosition] ?? NULL;

			if($validate === NULL) {
				$guardsRoute = $guardsDefault;
			} else if(self::isClosure($tokens, $validate[0])) {
				// `quick()` ignore `addValidate` quand `validate` est une closure (framework/core/Module.php)
				$guardsRoute = [];
				$addValidate = NULL;
			} else {
				$guardsRoute = self::getStrings($tokens, ...$validate);
			}

			if($addValidate !== NULL) {
				$guardsRoute = array_merge($guardsRoute, self::getStrings($tokens, ...$addValidate));
			}

			// Une route de collection valide chaque élément de `$data->c` (framework/core/Module.php)
			$receiver = str_contains($method, 'Collection') ? '$data->c' : '$data->e';

			foreach($guardsRoute as $guard) {
				$guards[] = $receiver.'->'.$guard;
			}

		}

		$guards = array_merge($guards, self::getGuards($tokens, $start, $end));
		$csv = self::hasDataFile($tokens, $start, $end);

		$routes = [];

		foreach($names as $route) {
			$routes[] = [$route, $csv, $guards];
		}

		return $routes;

	}

	private static function hasDataFile(array $tokens, int $start, int $end): bool {

		for($k = $start; $k < $end; $k++) {

			// Un zip se sert en en-têtes écrits à la main (précédent : company/page/configuration.p.php), sans action
			if(
				$tokens[$k][0] === T_CONSTANT_ENCAPSED_STRING and
				str_contains($tokens[$k][1], 'Content-Type: application/zip')
			) {
				return TRUE;
			}

			if($tokens[$k][0] !== T_NEW) {
				continue;
			}

			$class = ltrim($tokens[$k + 1][1], '\\');

			if($class === 'CsvAction' or $class === 'XlsxAction') {
				return TRUE;
			}

			if(
				$class === 'DataAction' and
				($tokens[$k + 2][1] ?? NULL) === '('
			) {

				$close = \dev\SentinelLib::getClosing($tokens, $k + 2);

				for($m = $k + 3; $m < $close; $m++) {
					if(
						ltrim($tokens[$m][1], '\\') === 'Action' and
						$tokens[$m + 1][0] === T_DOUBLE_COLON and
						$tokens[$m + 2][1] === 'CSV'
					) {
						return TRUE;
					}
				}

			}

		}

		return FALSE;

	}

	private static function getGuards(array $tokens, int $start, int $end): array {

		$guards = [];

		for($k = $start; $k < $end; $k++) {

			if(($tokens[$k + 2][1] ?? NULL) !== '(') {
				continue;
			}

			$name = $tokens[$k + 1][1];

			if(
				$tokens[$k][0] === T_OBJECT_OPERATOR and
				$name === 'validate'
			) {

				$receiver = self::getReceiver($tokens, $k, $start);

				foreach(self::getStrings($tokens, $k + 3, \dev\SentinelLib::getClosing($tokens, $k + 2)) as $guard) {
					$guards[] = $receiver.'->'.$guard;
				}

			} else if(
				$tokens[$k][0] === T_DOUBLE_COLON and
				$name === 'validateConnected'
			) {

				foreach(self::getStrings($tokens, $k + 3, \dev\SentinelLib::getClosing($tokens, $k + 2)) as $guard) {
					$guards[] = $tokens[$k - 1][1].'::getConnected()->'.$guard;
				}

			} else if(
				$tokens[$k][0] === T_OBJECT_OPERATOR and
				preg_match('/^(can|accept)[A-Z]/', $name) === 1
			) {

				$close = \dev\SentinelLib::getClosing($tokens, $k + 2);
				$next = array_map('strtolower', array_column(array_slice($tokens, $close + 1, 5), 1));

				// `?:` n'est pas un jeton : l'analyseur rend `?` puis `:`
				if(
					array_slice($next, 0, 3) === ['?', ':', 'throw'] or
					array_slice($next, 0, 4) === ['===', 'false', ')', 'throw'] or
					$next === ['===', 'false', ')', '{', 'throw']
				) {
					$guards[] = self::getReceiver($tokens, $k, $start).'->'.$name;
				}

			}

		}

		return $guards;

	}

	/**
	 * Le texte de l'expression qui précède `->` : on remonte jusqu'au début de l'instruction ou de
	 * l'opérande, en sautant les appels et les index qu'elle contient.
	 */
	private static function getReceiver(array $tokens, int $operator, int $start): string {

		$depth = 0;
		$m = $operator - 1;

		while($m >= $start) {

			$text = $tokens[$m][1];

			if($text === ')' or $text === ']') {
				$depth++;
			} else if($text === '(' or $text === '[') {

				if($depth === 0) {
					break;
				}

				$depth--;

			} else if(
				$depth === 0 and
				(
					in_array($text, [';', '{', '}', '=', ',', '?', ':', '.', '!'], TRUE) or
					in_array($tokens[$m][0], [T_RETURN, T_DOUBLE_ARROW, T_LOGICAL_AND, T_LOGICAL_OR, T_BOOLEAN_AND, T_BOOLEAN_OR, T_THROW, T_ECHO], TRUE)
				)
			) {
				break;
			}

			$m--;

		}

		return implode('', array_column(array_slice($tokens, $m + 1, $operator - $m - 1), 1));

	}

	private static function getStrings(array $tokens, int $start, int $end): array {

		$strings = [];

		for($k = $start; $k < $end; $k++) {
			if($tokens[$k][0] === T_CONSTANT_ENCAPSED_STRING) {
				$strings[] = substr($tokens[$k][1], 1, -1);
			}
		}

		return $strings;

	}

	/**
	 * Une paire passée en closure ne se lit pas : ses chaînes ne sont pas des noms de garde.
	 */
	private static function isClosure(array $tokens, int $start): bool {
		return in_array($tokens[$start][0], [T_FN, T_FUNCTION, T_STATIC], TRUE);
	}

	private static function splitArguments(array $tokens, int $start, int $end): array {

		$arguments = [];
		$from = $start;

		for($k = $start; $k < $end; $k++) {

			$type = $tokens[$k][0];

			if(in_array($type, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], TRUE)) {
				$k = \dev\SentinelLib::getClosing($tokens, $k);
			} else if($type === ',') {
				$arguments[] = [$from, $k];
				$from = $k + 1;
			}

		}

		if($from < $end) {
			$arguments[] = [$from, $end];
		}

		return $arguments;

	}

}
?>
