<?php
Route::register([
	'DELETE' => [
	],
	'GET' => [
		'/.well-known/apple-app-site-association' => [
			'request' => 'selling/wellKnown',
			'priority' => 5,
			'route' => ['.well-known', 'apple-app-site-association'],
		],
		'/.well-known/assetlinks.json' => [
			'request' => 'selling/wellKnown',
			'priority' => 5,
			'route' => ['.well-known', 'assetlinks.json'],
		],
		'/@/analyses/comptabilite' => [
			'request' => 'overview/analysis',
			'priority' => 5,
			'route' => ['@', 'analyses', 'comptabilite'],
		],
		'/@/analyses/comptabilite-3d' => [
			'request' => 'town/town',
			'priority' => 5,
			'route' => ['@', 'analyses', 'comptabilite-3d'],
		],
		'/@/analyses/comptabilite/{view}' => [
			'request' => 'overview/analysis',
			'priority' => 5,
			'route' => ['@', 'analyses', 'comptabilite', '{view}'],
		],
		'/@/banque/operation/{id}' => [
			'request' => 'bank/cashflow',
			'priority' => 5,
			'route' => ['@', 'banque', 'operation', '{id}'],
		],
		'/@/banque/operations' => [
			'request' => 'bank/cashflow',
			'priority' => 5,
			'route' => ['@', 'banque', 'operations'],
		],
		'/@/cahier-de-caisse' => [
			'request' => 'cash/index',
			'priority' => 5,
			'route' => ['@', 'cahier-de-caisse'],
		],
		'/@/cahier-de-caisse/operation/{id}' => [
			'request' => 'cash/cash',
			'priority' => 5,
			'route' => ['@', 'cahier-de-caisse', 'operation', '{id}'],
		],
		'/@/cahier-de-caisse/panneau' => [
			'request' => 'cash/index',
			'priority' => 5,
			'route' => ['@', 'cahier-de-caisse', 'panneau'],
		],
		'/@/company/accountingHelp' => [
			'request' => 'company/accountingHelp',
			'priority' => 5,
			'route' => ['@', 'company', 'accountingHelp'],
		],
		'/@/configuration/accounting' => [
			'request' => 'company/configuration',
			'priority' => 5,
			'route' => ['@', 'configuration', 'accounting'],
		],
		'/@/emprunt/{id}' => [
			'request' => 'loan/index',
			'priority' => 5,
			'route' => ['@', 'emprunt', '{id}'],
		],
		'/@/emprunts' => [
			'request' => 'loan/index',
			'priority' => 5,
			'route' => ['@', 'emprunts'],
		],
		'/@/etats-financiers/' => [
			'request' => 'overview/index',
			'priority' => 5,
			'route' => ['@', 'etats-financiers'],
		],
		'/@/etats-financiers/bilan:poste' => [
			'request' => 'overview/balanceSheet',
			'priority' => 5,
			'route' => ['@', 'etats-financiers', 'bilan:poste'],
		],
		'/@/etats-financiers/exercice:creances' => [
			'request' => 'overview/firstMicro',
			'priority' => 5,
			'route' => ['@', 'etats-financiers', 'exercice:creances'],
		],
		'/@/etats-financiers/exercice:seuils' => [
			'request' => 'overview/threshold',
			'priority' => 5,
			'route' => ['@', 'etats-financiers', 'exercice:seuils'],
		],
		'/@/etats-financiers/{view}' => [
			'request' => 'overview/index',
			'priority' => 5,
			'route' => ['@', 'etats-financiers', '{view}'],
		],
		'/@/facturation-electronique/achats/' => [
			'request' => 'invoicing/index',
			'priority' => 5,
			'route' => ['@', 'facturation-electronique', 'achats'],
		],
		'/@/facturation-electronique/e-reporting/' => [
			'request' => 'invoicing/reporting',
			'priority' => 5,
			'route' => ['@', 'facturation-electronique', 'e-reporting'],
		],
		'/@/facturation-electronique/facture/{id}' => [
			'request' => 'invoicing/invoicing',
			'priority' => 5,
			'route' => ['@', 'facturation-electronique', 'facture', '{id}'],
		],
		'/@/facturation-electronique/ventes/' => [
			'request' => 'invoicing/index',
			'priority' => 5,
			'route' => ['@', 'facturation-electronique', 'ventes'],
		],
		'/@/immobilisations' => [
			'request' => 'asset/amortization',
			'priority' => 5,
			'route' => ['@', 'immobilisations'],
		],
		'/@/immobilisations/acquisitions' => [
			'request' => 'asset/amortization',
			'priority' => 5,
			'route' => ['@', 'immobilisations', 'acquisitions'],
		],
		'/@/immobilisations/simulation' => [
			'request' => 'asset/amortization',
			'priority' => 5,
			'route' => ['@', 'immobilisations', 'simulation'],
		],
		'/@/import/achats' => [
			'request' => 'preaccounting/purchase',
			'priority' => 5,
			'route' => ['@', 'import', 'achats'],
		],
		'/@/import/achats:synthese' => [
			'request' => 'preaccounting/purchase',
			'priority' => 5,
			'route' => ['@', 'import', 'achats:synthese'],
		],
		'/@/import/banque' => [
			'request' => 'preaccounting/bank',
			'priority' => 5,
			'route' => ['@', 'import', 'banque'],
		],
		'/@/import/importer' => [
			'request' => 'preaccounting/import',
			'priority' => 5,
			'route' => ['@', 'import', 'importer'],
		],
		'/@/import/ventes' => [
			'request' => 'preaccounting/sale',
			'priority' => 5,
			'route' => ['@', 'import', 'ventes'],
		],
		'/@/import/ventes:regulariser' => [
			'request' => 'preaccounting/sale',
			'priority' => 5,
			'route' => ['@', 'import', 'ventes:regulariser'],
		],
		'/@/import/ventes:synthese' => [
			'request' => 'preaccounting/sale',
			'priority' => 5,
			'route' => ['@', 'import', 'ventes:synthese'],
		],
		'/@/invoicing/invoicing:updatePayment' => [
			'request' => 'invoicing/invoicing',
			'priority' => 5,
			'route' => ['@', 'invoicing', 'invoicing:updatePayment'],
		],
		'/@/journal-de-caisse' => [
			'request' => 'cash/index',
			'priority' => 5,
			'route' => ['@', 'journal-de-caisse'],
		],
		'/@/journal/balance' => [
			'request' => 'journal/balance',
			'priority' => 5,
			'route' => ['@', 'journal', 'balance'],
		],
		'/@/journal/comptes-de-tiers' => [
			'request' => 'journal/thirdPartyBalance',
			'priority' => 5,
			'route' => ['@', 'journal', 'comptes-de-tiers'],
		],
		'/@/journal/grand-livre' => [
			'request' => 'journal/book',
			'priority' => 5,
			'route' => ['@', 'journal', 'grand-livre'],
		],
		'/@/journal/journalCode' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode'],
		],
		'/@/journal/journalCode:accounts' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:accounts'],
		],
		'/@/journal/journalCode:create' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:create'],
		],
		'/@/journal/livre-journal' => [
			'request' => 'journal/operations',
			'priority' => 5,
			'route' => ['@', 'journal', 'livre-journal'],
		],
		'/@/journal/livre-journal-des-recettes' => [
			'request' => 'journal/incomeBook',
			'priority' => 5,
			'route' => ['@', 'journal', 'livre-journal-des-recettes'],
		],
		'/@/journal/operation/{id}' => [
			'request' => 'journal/operation',
			'priority' => 5,
			'route' => ['@', 'journal', 'operation', '{id}'],
		],
		'/@/journal/registre-des-achats' => [
			'request' => 'journal/purchaseBook',
			'priority' => 5,
			'route' => ['@', 'journal', 'registre-des-achats'],
		],
		'/@/journal/trames' => [
			'request' => 'journal/pattern',
			'priority' => 5,
			'route' => ['@', 'journal', 'trames'],
		],
		'/@/justificatifs' => [
			'request' => 'proof/index',
			'priority' => 5,
			'route' => ['@', 'justificatifs'],
		],
		'/@/justificatifs:archive' => [
			'request' => 'proof/index',
			'priority' => 5,
			'route' => ['@', 'justificatifs:archive'],
		],
		'/@/justificatifs:zip' => [
			'request' => 'proof/index',
			'priority' => 5,
			'route' => ['@', 'justificatifs:zip'],
		],
		'/@/liasse-fiscale' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale'],
		],
		'/@/liasse-fiscale:createAssociate' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:createAssociate'],
		],
		'/@/liasse-fiscale:createDeposit' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:createDeposit'],
		],
		'/@/liasse-fiscale:createLine' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:createLine'],
		],
		'/@/liasse-fiscale:createSubsidiary' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:createSubsidiary'],
		],
		'/@/liasse-fiscale:detail' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detail'],
		],
		'/@/liasse-fiscale:detailDisposal' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detailDisposal'],
		],
		'/@/liasse-fiscale:detailExemption' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detailExemption'],
		],
		'/@/liasse-fiscale:detailFixedAsset' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detailFixedAsset'],
		],
		'/@/liasse-fiscale:detailLine' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detailLine'],
		],
		'/@/liasse-fiscale:detailProvision' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detailProvision'],
		],
		'/@/liasse-fiscale:detailResult' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detailResult'],
		],
		'/@/liasse-fiscale:detailShare' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:detailShare'],
		],
		'/@/liasse-fiscale:lines' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:lines'],
		],
		'/@/liasse-fiscale:pdf' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:pdf'],
		],
		'/@/liasse-fiscale:updateAncillary' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:updateAncillary'],
		],
		'/@/liasse-fiscale:updateAssociate' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:updateAssociate'],
		],
		'/@/liasse-fiscale:updateDeposit' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:updateDeposit'],
		],
		'/@/liasse-fiscale:updateLine' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:updateLine'],
		],
		'/@/liasse-fiscale:updateSubsidiary' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:updateSubsidiary'],
		],
		'/@/mes-justificatifs' => [
			'request' => 'proof/mine',
			'priority' => 5,
			'route' => ['@', 'mes-justificatifs'],
		],
		'/@/preaccounting/suggestion:reconciliate' => [
			'request' => 'preaccounting/suggestion',
			'priority' => 5,
			'route' => ['@', 'preaccounting', 'suggestion:reconciliate'],
		],
		'/@/previsionnel-financier' => [
			'request' => 'projection/projection',
			'priority' => 5,
			'route' => ['@', 'previsionnel-financier'],
		],
		'/@/vente-externe/{id}' => [
			'request' => 'external/document',
			'priority' => 5,
			'route' => ['@', 'vente-externe', '{id}'],
		],
		'/@/ventes-a-importer' => [
			'request' => 'external/waiting',
			'priority' => 5,
			'route' => ['@', 'ventes-a-importer'],
		],
		'/abonnement/{id}' => [
			'request' => 'pass/pass',
			'priority' => 5,
			'route' => ['abonnement', '{id}'],
		],
		'/adherent/{id}' => [
			'request' => 'amap/customer',
			'priority' => 5,
			'route' => ['adherent', '{id}'],
		],
		'/aide' => [
			'request' => 'learning/help',
			'priority' => 5,
			'route' => ['aide'],
		],
		'/aide/formations-comptabilite' => [
			'request' => 'learning/help',
			'priority' => 5,
			'route' => ['aide', 'formations-comptabilite'],
		],
		'/amap/{id@int}' => [
			'request' => 'amap/home',
			'priority' => 5,
			'route' => ['amap', '{id@int}'],
		],
		'/amap/{id@int}/adherer' => [
			'request' => 'amap/membershipRequest',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'adherer'],
		],
		'/amap/{id@int}/adherer/confirmer' => [
			'request' => 'amap/membershipRequest',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'adherer', 'confirmer'],
		],
		'/amap/{id@int}/adhesion' => [
			'request' => 'amap/home',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'adhesion'],
		],
		'/amap/{id@int}/charte' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'charte'],
		],
		'/amap/{id@int}/charte/pdf' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'charte', 'pdf'],
		],
		'/amap/{id@int}/collectif-ferme' => [
			'request' => 'amap/home',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'collectif-ferme'],
		],
		'/amap/{id@int}/contrats' => [
			'request' => 'amap/home',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'contrats'],
		],
		'/amap/{id@int}/contrats/souscrire' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'contrats', 'souscrire'],
		],
		'/amap/{id@int}/contrats/{contract@int}/souscrire' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'contrats', '{contract@int}', 'souscrire'],
		],
		'/amap/{id@int}/decouvrir' => [
			'request' => 'amap/home',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'decouvrir'],
		],
		'/amap/{id@int}/distribution' => [
			'request' => 'amap/home',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'distribution'],
		],
		'/amap/{id@int}/entrer' => [
			'request' => 'amap/membershipRequest',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'entrer'],
		],
		'/amap/{id@int}/partager' => [
			'request' => 'amap/subscriptionInvitation',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'partager'],
		],
		'/amap/{id@int}/permanences' => [
			'request' => 'amap/volunteer',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'permanences'],
		],
		'/amap/{id@int}/rappels/arreter' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'rappels', 'arreter'],
		],
		'/amap/{id@int}/reglements' => [
			'request' => 'amap/home',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'reglements'],
		],
		'/amap/{id@int}/souscriptions/{subscription@int}' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'souscriptions', '{subscription@int}'],
		],
		'/api/demande' => [
			'request' => 'api/request',
			'priority' => 5,
			'route' => ['api', 'demande'],
		],
		'/api/demandes' => [
			'request' => 'api/request',
			'priority' => 5,
			'route' => ['api', 'demandes'],
		],
		'/api/oauth/authorize' => [
			'request' => 'api/authorize',
			'priority' => 5,
			'route' => ['api', 'oauth', 'authorize'],
		],
		'/api/oauth/demo' => [
			'request' => 'api/demo',
			'priority' => 5,
			'route' => ['api', 'oauth', 'demo'],
		],
		'/api/oauth/demo/callback' => [
			'request' => 'api/demo',
			'priority' => 5,
			'route' => ['api', 'oauth', 'demo', 'callback'],
		],
		'/articles/' => [
			'request' => 'learning/help',
			'priority' => 5,
			'route' => ['articles'],
		],
		'/articles/index' => [
			'request' => 'learning/help',
			'priority' => 5,
			'route' => ['articles', 'index'],
		],
		'/articles/{category}/{fqn}' => [
			'request' => 'learning/help',
			'priority' => 5,
			'route' => ['articles', '{category}', '{fqn}'],
		],
		'/autres-groupes' => [
			'request' => 'structure/visitor',
			'priority' => 5,
			'route' => ['autres-groupes'],
		],
		'/banque/imports' => [
			'request' => 'bank/import',
			'priority' => 5,
			'route' => ['banque', 'imports'],
		],
		'/banque/imports:import' => [
			'request' => 'bank/import',
			'priority' => 5,
			'route' => ['banque', 'imports:import'],
		],
		'/banque/imports:reading' => [
			'request' => 'bank/import',
			'priority' => 5,
			'route' => ['banque', 'imports:reading'],
		],
		'/cagnotte/{id}' => [
			'request' => 'payment/wallet',
			'priority' => 5,
			'route' => ['cagnotte', '{id}'],
		],
		'/cagnotte/{id}/crediter' => [
			'request' => 'payment/wallet',
			'priority' => 5,
			'route' => ['cagnotte', '{id}', 'crediter'],
		],
		'/caisse-mobile/oauth' => [
			'request' => 'selling/mobile',
			'priority' => 5,
			'route' => ['caisse-mobile', 'oauth'],
		],
		'/caisse/coquille' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', 'coquille'],
		],
		'/caisse/service-worker.js' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', 'service-worker.js'],
		],
		'/caisse/{id@int}/' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', '{id@int}'],
		],
		'/caisse/{id@int}/articles' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', '{id@int}', 'articles'],
		],
		'/caisse/{id@int}/configuration' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', '{id@int}', 'configuration'],
		],
		'/caisse/{id@int}/encours/{subId@int}' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', '{id@int}', 'encours', '{subId@int}'],
		],
		'/caisse/{id@int}/postes' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', '{id@int}', 'postes'],
		],
		'/caisse/{id@int}/vente/{subId@int}' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', '{id@int}', 'vente', '{subId@int}'],
		],
		'/caisse/{id@int}/ventes' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['caisse', '{id@int}', 'ventes'],
		],
		'/client/{id}' => [
			'request' => 'selling/customer',
			'priority' => 5,
			'route' => ['client', '{id}'],
		],
		'/commande/{id}' => [
			'request' => 'selling/order',
			'priority' => 5,
			'route' => ['commande', '{id}'],
		],
		'/commande/{id}/carte' => [
			'request' => 'pass/card',
			'priority' => 5,
			'route' => ['commande', '{id}', 'carte'],
		],
		'/commandes/particuliers' => [
			'request' => 'selling/order',
			'priority' => 5,
			'route' => ['commandes', 'particuliers'],
		],
		'/commandes/professionnels/{structure}' => [
			'request' => 'selling/order',
			'priority' => 5,
			'route' => ['commandes', 'professionnels', '{structure}'],
		],
		'/comptabilite/decouvrir' => [
			'request' => 'company/public',
			'priority' => 5,
			'route' => ['comptabilite', 'decouvrir'],
		],
		'/comptabilite/demarrer' => [
			'request' => 'company/public',
			'priority' => 5,
			'route' => ['comptabilite', 'demarrer'],
		],
		'/comptabilite/parametrer' => [
			'request' => 'company/public',
			'priority' => 5,
			'route' => ['comptabilite', 'parametrer'],
		],
		'/declaration-de-tva' => [
			'request' => 'vat/vat',
			'priority' => 5,
			'route' => ['declaration-de-tva'],
		],
		'/declaration-de-tva/detail' => [
			'request' => 'vat/vat',
			'priority' => 5,
			'route' => ['declaration-de-tva', 'detail'],
		],
		'/declaration-des-honoraires' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['declaration-des-honoraires'],
		],
		'/demarrer/amap' => [
			'request' => 'structure/structure',
			'priority' => 5,
			'route' => ['demarrer', 'amap'],
		],
		'/demarrer/education' => [
			'request' => 'structure/structure',
			'priority' => 5,
			'route' => ['demarrer', 'education'],
		],
		'/demarrer/ferme' => [
			'request' => 'structure/structure',
			'priority' => 5,
			'route' => ['demarrer', 'ferme'],
		],
		'/demarrer/groupement' => [
			'request' => 'structure/structure',
			'priority' => 5,
			'route' => ['demarrer', 'groupement'],
		],
		'/demarrer/reseau' => [
			'request' => 'structure/structure',
			'priority' => 5,
			'route' => ['demarrer', 'reseau'],
		],
		'/design/' => [
			'request' => 'design/index',
			'priority' => 5,
			'route' => ['design'],
		],
		'/design/abonnements' => [
			'request' => 'design/index',
			'priority' => 5,
			'route' => ['design', 'abonnements'],
		],
		'/design/web-mobile' => [
			'request' => 'design/index',
			'priority' => 5,
			'route' => ['design', 'web-mobile'],
		],
		'/developer/postman-collection.json' => [
			'request' => 'main/developer',
			'priority' => 5,
			'route' => ['developer', 'postman-collection.json'],
		],
		'/discord' => [
			'request' => 'communication/discord',
			'priority' => 5,
			'route' => ['discord'],
		],
		'/doc/' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc'],
		],
		'/doc/accounting' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting'],
		],
		'/doc/accounting:accrual' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:accrual'],
		],
		'/doc/accounting:ancillary' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:ancillary'],
		],
		'/doc/accounting:asset' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:asset'],
		],
		'/doc/accounting:bank' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:bank'],
		],
		'/doc/accounting:cash' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:cash'],
		],
		'/doc/accounting:import' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:import'],
		],
		'/doc/accounting:linked' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:linked'],
		],
		'/doc/accounting:patterns' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:patterns'],
		],
		'/doc/accounting:projection' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:projection'],
		],
		'/doc/accounting:proof' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:proof'],
		],
		'/doc/accounting:receipts' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:receipts'],
		],
		'/doc/accounting:reconciliate' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:reconciliate'],
		],
		'/doc/accounting:selfConsumption' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:selfConsumption'],
		],
		'/doc/accounting:start' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:start'],
		],
		'/doc/accounting:stripe' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:stripe'],
		],
		'/doc/accounting:taxReturn' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:taxReturn'],
		],
		'/doc/accounting:vat' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'accounting:vat'],
		],
		'/doc/admin/' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'admin'],
		],
		'/doc/amap/adherents' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'adherents'],
		],
		'/doc/amap/adhesions' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'adhesions'],
		],
		'/doc/amap/contrats' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'contrats'],
		],
		'/doc/amap/demarrer' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'demarrer'],
		],
		'/doc/amap/formulaire' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'formulaire'],
		],
		'/doc/amap/permanences' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'permanences'],
		],
		'/doc/amap/producteur' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'producteur'],
		],
		'/doc/amap/producteurs' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'producteurs'],
		],
		'/doc/amap/reglements' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'reglements'],
		],
		'/doc/amap/souscriptions' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'amap', 'souscriptions'],
		],
		'/doc/communication:website' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'communication:website'],
		],
		'/doc/editor' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'editor'],
		],
		'/doc/hr' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'hr'],
		],
		'/doc/import' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import'],
		],
		'/doc/import:amapCustomers' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import:amapCustomers'],
		],
		'/doc/import:amapCustomersExport' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import:amapCustomersExport'],
		],
		'/doc/import:customers' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import:customers'],
		],
		'/doc/import:prices' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import:prices'],
		],
		'/doc/import:products' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import:products'],
		],
		'/doc/import:series' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import:series'],
		],
		'/doc/import:thirdParties' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'import:thirdParties'],
		],
		'/doc/invoicing' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing'],
		],
		'/doc/invoicing:configuration' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing:configuration'],
		],
		'/doc/invoicing:faq' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing:faq'],
		],
		'/doc/invoicing:faqUsage' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing:faqUsage'],
		],
		'/doc/invoicing:features' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing:features'],
		],
		'/doc/invoicing:start' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing:start'],
		],
		'/doc/invoicing:status' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing:status'],
		],
		'/doc/invoicing:usage' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'invoicing:usage'],
		],
		'/doc/main:design' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'main:design'],
		],
		'/doc/main:help' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'main:help'],
		],
		'/doc/selling:external' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:external'],
		],
		'/doc/selling:externalBalance' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:externalBalance'],
		],
		'/doc/selling:invoicing' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:invoicing'],
		],
		'/doc/selling:market' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:market'],
		],
		'/doc/selling:partner' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:partner'],
		],
		'/doc/selling:pricing' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:pricing'],
		],
		'/doc/selling:product' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:product'],
		],
		'/doc/selling:stripe' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:stripe'],
		],
		'/doc/selling:sumup' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:sumup'],
		],
		'/doc/selling:wallet' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'selling:wallet'],
		],
		'/doc/shop:settings' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'shop:settings'],
		],
		'/doc/shop:shared' => [
			'request' => 'main/doc',
			'priority' => 5,
			'route' => ['doc', 'shop:shared'],
		],
		'/espace-client' => [
			'request' => 'main/index',
			'priority' => 5,
			'route' => ['espace-client'],
		],
		'/etats-financiers/declaration-de-tva/operations' => [
			'request' => 'vat/vat',
			'priority' => 5,
			'route' => ['etats-financiers', 'declaration-de-tva', 'operations'],
		],
		'/facture/{id}' => [
			'request' => 'selling/invoice',
			'priority' => 5,
			'route' => ['facture', '{id}'],
		],
		'/facture/{id}/telecharger' => [
			'request' => 'selling/invoice',
			'priority' => 5,
			'route' => ['facture', '{id}', 'telecharger'],
		],
		'/factures/particuliers' => [
			'request' => 'selling/order',
			'priority' => 5,
			'route' => ['factures', 'particuliers'],
		],
		'/factures/{id}/telecharger' => [
			'request' => 'selling/order',
			'priority' => 5,
			'route' => ['factures', '{id}', 'telecharger'],
		],
		'/faq' => [
			'request' => 'learning/faq',
			'priority' => 5,
			'route' => ['faq'],
		],
		'/fees/assign' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'assign'],
		],
		'/ferme/{id}' => [
			'request' => 'structure/profile',
			'priority' => 5,
			'route' => ['ferme', '{id}'],
		],
		'/ferme/{id}/abonnements' => [
			'request' => 'pass/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'abonnements'],
		],
		'/ferme/{id}/accueil' => [
			'request' => 'dashboard/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil'],
		],
		'/ferme/{id}/accueil/bloc/{name}' => [
			'request' => 'dashboard/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil', 'bloc', '{name}'],
		],
		'/ferme/{id}/accueil/blocs' => [
			'request' => 'dashboard/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil', 'blocs'],
		],
		'/ferme/{id}/accueil/choisir/{name}' => [
			'request' => 'dashboard/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil', 'choisir', '{name}'],
		],
		'/ferme/{id}/accueil/menu' => [
			'request' => 'dashboard/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil', 'menu'],
		],
		'/ferme/{id}/accueil/nouveau' => [
			'request' => 'dashboard/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil', 'nouveau'],
		],
		'/ferme/{id}/accueil/personnaliser' => [
			'request' => 'dashboard/preference',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil', 'personnaliser'],
		],
		'/ferme/{id}/accueil/pilotage' => [
			'request' => 'dashboard/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'accueil', 'pilotage'],
		],
		'/ferme/{id}/achats' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'achats'],
		],
		'/ferme/{id}/adherents' => [
			'request' => 'amap/customer',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'adherents'],
		],
		'/ferme/{id}/amap' => [
			'request' => 'amap/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap'],
		],
		'/ferme/{id}/amap/{amap}' => [
			'request' => 'amap/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}'],
		],
		'/ferme/{id}/amap/{amap}/contrats' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats'],
		],
		'/ferme/{id}/amap/{amap}/contrats/creer' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', 'creer'],
		],
		'/ferme/{id}/amap/{amap}/contrats/creer/calendrier' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', 'creer', 'calendrier'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/attente' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'attente'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/bilan' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'bilan'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/distributions' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'distributions'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/inscrire' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'inscrire'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/periode' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'periode'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'produits'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'publier'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'reglages'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglement' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'reglement'],
		],
		'/ferme/{id}/amap/{amap}/contrats/{contract@int}/type' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'contrats', '{contract@int}', 'type'],
		],
		'/ferme/{id}/amap/{amap}/distributions/{distribution@int}/feuille' => [
			'request' => 'amap/sheet',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'distributions', '{distribution@int}', 'feuille'],
		],
		'/ferme/{id}/amap/{amap}/reglements' => [
			'request' => 'amap/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'reglements'],
		],
		'/ferme/{id}/amap/{amap}/reglements/echeances/{date}' => [
			'request' => 'amap/subscriptionPayment',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'reglements', 'echeances', '{date}'],
		],
		'/ferme/{id}/amap/{amap}/retrait' => [
			'request' => 'amap/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'retrait'],
		],
		'/ferme/{id}/amap/{amap}/souscriptions/{subscription@int}' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'amap', '{amap}', 'souscriptions', '{subscription@int}'],
		],
		'/ferme/{id}/analyses/cultures' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'cultures'],
		],
		'/ferme/{id}/analyses/cultures/{season}/{category}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'cultures', '{season}', '{category}'],
		],
		'/ferme/{id}/analyses/planning' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'planning'],
		],
		'/ferme/{id}/analyses/planning/{year}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'planning', '{year}'],
		],
		'/ferme/{id}/analyses/planning/{year}/{category}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'planning', '{year}', '{category}'],
		],
		'/ferme/{id}/analyses/ventes' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'ventes'],
		],
		'/ferme/{id}/analyses/ventes/variantesAi' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'ventes', 'variantesAi'],
		],
		'/ferme/{id}/analyses/ventes/{year}/{category}' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'ventes', '{year}', '{category}'],
		],
		'/ferme/{id}/analyses/ventes/{year}/{category}/compare/{compare}' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'analyses', 'ventes', '{year}', '{category}', 'compare', '{compare}'],
		],
		'/ferme/{id}/archives' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'archives'],
		],
		'/ferme/{id}/assolement' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'assolement'],
		],
		'/ferme/{id}/assolement/{season}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'assolement', '{season}'],
		],
		'/ferme/{id}/bibliotheque' => [
			'request' => 'plant/community',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'bibliotheque'],
		],
		'/ferme/{id}/bibliotheque/mois/{month@int}' => [
			'request' => 'plant/community',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'bibliotheque', 'mois', '{month@int}'],
		],
		'/ferme/{id}/bibliotheque/variete/{reference@int}' => [
			'request' => 'plant/community',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'bibliotheque', 'variete', '{reference@int}'],
		],
		'/ferme/{id}/bibliotheque/{plant}' => [
			'request' => 'plant/community',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'bibliotheque', '{plant}'],
		],
		'/ferme/{id}/bilan' => [
			'request' => 'amap/review',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'bilan'],
		],
		'/ferme/{id}/boutique/{shop}' => [
			'request' => 'shop/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'boutique', '{shop}'],
		],
		'/ferme/{id}/boutique/{shop}/qrcode' => [
			'request' => 'shop/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'boutique', '{shop}', 'qrcode'],
		],
		'/ferme/{id}/boutique/{shop}/qrcode/telecharger' => [
			'request' => 'shop/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'boutique', '{shop}', 'qrcode', 'telecharger'],
		],
		'/ferme/{id}/boutiques' => [
			'request' => 'shop/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'boutiques'],
		],
		'/ferme/{id}/cagnottes' => [
			'request' => 'payment/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'cagnottes'],
		],
		'/ferme/{id}/cagnottes-adherents' => [
			'request' => 'amap/subscriptionPayment',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'cagnottes-adherents'],
		],
		'/ferme/{id}/caisse' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'caisse'],
		],
		'/ferme/{id}/campagnes' => [
			'request' => 'selling/campaign',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'campagnes'],
		],
		'/ferme/{id}/cartographie' => [
			'request' => 'map/map',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'cartographie'],
		],
		'/ferme/{id}/cartographie/{season}' => [
			'request' => 'map/map',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'cartographie', '{season}'],
		],
		'/ferme/{id}/catalogues' => [
			'request' => 'catalog/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'catalogues'],
		],
		'/ferme/{id}/clients' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'clients'],
		],
		'/ferme/{id}/clients/particuliers' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'clients', 'particuliers'],
		],
		'/ferme/{id}/clients/professionnels' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'clients', 'professionnels'],
		],
		'/ferme/{id}/configuration/adherents' => [
			'request' => 'structure/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'adherents'],
		],
		'/ferme/{id}/configuration/charte' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'charte'],
		],
		'/ferme/{id}/configuration/commercialisation' => [
			'request' => 'structure/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'commercialisation'],
		],
		'/ferme/{id}/configuration/cotisation' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'cotisation'],
		],
		'/ferme/{id}/configuration/distributions' => [
			'request' => 'structure/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'distributions'],
		],
		'/ferme/{id}/configuration/fonctionnalites' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'fonctionnalites'],
		],
		'/ferme/{id}/configuration/formulaire' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'formulaire'],
		],
		'/ferme/{id}/configuration/permanences' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'permanences'],
		],
		'/ferme/{id}/configuration/production' => [
			'request' => 'structure/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'production'],
		],
		'/ferme/{id}/configuration/rappels' => [
			'request' => 'amap/configuration',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'configuration', 'rappels'],
		],
		'/ferme/{id}/contacts' => [
			'request' => 'mail/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'contacts'],
		],
		'/ferme/{id}/cotisations' => [
			'request' => 'amap/membership',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'cotisations'],
		],
		'/ferme/{id}/date/{date}' => [
			'request' => 'shop/date',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'date', '{date}'],
		],
		'/ferme/{id}/demandes' => [
			'request' => 'amap/membershipRequest',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'demandes'],
		],
		'/ferme/{id}/distributions' => [
			'request' => 'amap/distribution',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'distributions'],
		],
		'/ferme/{id}/distributions/{distribution@int}/feuille' => [
			'request' => 'amap/sheet',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'distributions', '{distribution@int}', 'feuille'],
		],
		'/ferme/{id}/equipe' => [
			'request' => 'structure/member',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'equipe'],
		],
		'/ferme/{id}/equipe/absences' => [
			'request' => 'hr/absence',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'equipe', 'absences'],
		],
		'/ferme/{id}/equipe/recapitulatif' => [
			'request' => 'hr/recap',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'equipe', 'recapitulatif'],
		],
		'/ferme/{id}/especes' => [
			'request' => 'plant/plant',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'especes'],
		],
		'/ferme/{id}/especes/{status}' => [
			'request' => 'plant/plant',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'especes', '{status}'],
		],
		'/ferme/{id}/etiquettes' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'etiquettes'],
		],
		'/ferme/{id}/factures' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'factures'],
		],
		'/ferme/{id}/fonctionnalites' => [
			'request' => 'structure/feature',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'fonctionnalites'],
		],
		'/ferme/{id}/interstitiel/{name}' => [
			'request' => 'structure/interstitial',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'interstitiel', '{name}'],
		],
		'/ferme/{id}/intervention/{week}/{action}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'intervention', '{week}', '{action}'],
		],
		'/ferme/{id}/itineraires' => [
			'request' => 'sequence/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'itineraires'],
		],
		'/ferme/{id}/itineraires/{status}' => [
			'request' => 'sequence/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'itineraires', '{status}'],
		],
		'/ferme/{id}/meteo' => [
			'request' => 'structure/structure',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'meteo'],
		],
		'/ferme/{id}/notes' => [
			'request' => 'note/note',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'notes'],
		],
		'/ferme/{id}/notifications' => [
			'request' => 'notification/notification',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'notifications'],
		],
		'/ferme/{id}/notifications/reglages' => [
			'request' => 'notification/notification',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'notifications', 'reglages'],
		],
		'/ferme/{id}/outils' => [
			'request' => 'toolbox/tool',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils'],
		],
		'/ferme/{id}/outils/densites' => [
			'request' => 'toolbox/density',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'densites'],
		],
		'/ferme/{id}/outils/eau' => [
			'request' => 'toolbox/waterReading',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'eau'],
		],
		'/ferme/{id}/outils/fertilisation' => [
			'request' => 'toolbox/fertilization',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'fertilisation'],
		],
		'/ferme/{id}/outils/materiel' => [
			'request' => 'toolbox/equipment',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'materiel'],
		],
		'/ferme/{id}/outils/paniers' => [
			'request' => 'toolbox/composition',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'paniers'],
		],
		'/ferme/{id}/outils/paniers/depart' => [
			'request' => 'toolbox/composition',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'paniers', 'depart'],
		],
		'/ferme/{id}/outils/paniers/especes' => [
			'request' => 'toolbox/composition',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'paniers', 'especes'],
		],
		'/ferme/{id}/outils/paniers/synthese' => [
			'request' => 'toolbox/composition',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'paniers', 'synthese'],
		],
		'/ferme/{id}/outils/paniers/vente' => [
			'request' => 'toolbox/compositionSale',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'paniers', 'vente'],
		],
		'/ferme/{id}/outils/pluviometrie' => [
			'request' => 'toolbox/rain',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'pluviometrie'],
		],
		'/ferme/{id}/outils/produits' => [
			'request' => 'toolbox/catalog',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'produits'],
		],
		'/ferme/{id}/outils/traitement' => [
			'request' => 'toolbox/treatment',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'outils', 'traitement'],
		],
		'/ferme/{id}/paniers' => [
			'request' => 'selling/basket',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'paniers'],
		],
		'/ferme/{id}/paniers/depart' => [
			'request' => 'toolbox/composition',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'paniers', 'depart'],
		],
		'/ferme/{id}/paniers/synthese' => [
			'request' => 'selling/basket',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'paniers', 'synthese'],
		],
		'/ferme/{id}/paniers/synthese/tous' => [
			'request' => 'selling/basket',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'paniers', 'synthese', 'tous'],
		],
		'/ferme/{id}/paniers/{season@int}' => [
			'request' => 'toolbox/composition',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'paniers', '{season@int}'],
		],
		'/ferme/{id}/paniers/{season@int}/synthese' => [
			'request' => 'toolbox/composition',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'paniers', '{season@int}', 'synthese'],
		],
		'/ferme/{id}/partage-des-donnees' => [
			'request' => 'structure/structure',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'partage-des-donnees'],
		],
		'/ferme/{id}/pepiniere' => [
			'request' => 'series/nursery',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'pepiniere'],
		],
		'/ferme/{id}/pepiniere/{season}' => [
			'request' => 'series/nursery',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'pepiniere', '{season}'],
		],
		'/ferme/{id}/permanences' => [
			'request' => 'amap/duty',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'permanences'],
		],
		'/ferme/{id}/plan' => [
			'request' => 'map/map',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'plan'],
		],
		'/ferme/{id}/plan-3d' => [
			'request' => 'map/scene',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'plan-3d'],
		],
		'/ferme/{id}/plan-3d/{season}' => [
			'request' => 'map/scene',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'plan-3d', '{season}'],
		],
		'/ferme/{id}/plan/demarrer' => [
			'request' => 'map/onboarding',
			'priority' => 1,
			'route' => ['ferme', '{id}', 'plan', 'demarrer'],
		],
		'/ferme/{id}/plan/{season}' => [
			'request' => 'map/map',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'plan', '{season}'],
		],
		'/ferme/{id}/planches' => [
			'request' => 'map/map',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planches'],
		],
		'/ferme/{id}/planches/{season}' => [
			'request' => 'map/map',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planches', '{season}'],
		],
		'/ferme/{id}/planning-v2/{screen}' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning-v2', '{screen}'],
		],
		'/ferme/{id}/planning-v2/{screen}/{a}' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning-v2', '{screen}', '{a}'],
		],
		'/ferme/{id}/planning-v2/{screen}/{a}/{b}' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning-v2', '{screen}', '{a}', '{b}'],
		],
		'/ferme/{id}/planning/absences' => [
			'request' => 'planning/absence',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'absences'],
		],
		'/ferme/{id}/planning/absences/{week@week}' => [
			'request' => 'planning/absence',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'absences', '{week@week}'],
		],
		'/ferme/{id}/planning/annee' => [
			'request' => 'planning/taskYear',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'annee'],
		],
		'/ferme/{id}/planning/annee/{week@week}' => [
			'request' => 'planning/taskYear',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'annee', '{week@week}'],
		],
		'/ferme/{id}/planning/daily' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'daily'],
		],
		'/ferme/{id}/planning/daily/{period}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'daily', '{period}'],
		],
		'/ferme/{id}/planning/daily/{period}/{subPeriod}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'daily', '{period}', '{subPeriod}'],
		],
		'/ferme/{id}/planning/intervention/{task}' => [
			'request' => 'planning/taskDetail',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'intervention', '{task}'],
		],
		'/ferme/{id}/planning/jour' => [
			'request' => 'planning/taskDay',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'jour'],
		],
		'/ferme/{id}/planning/jour/{week@week}' => [
			'request' => 'planning/taskDay',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'jour', '{week@week}'],
		],
		'/ferme/{id}/planning/personnaliser' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'personnaliser'],
		],
		'/ferme/{id}/planning/personnaliser/{week@week}' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'personnaliser', '{week@week}'],
		],
		'/ferme/{id}/planning/recoltes' => [
			'request' => 'planning/harvestWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'recoltes'],
		],
		'/ferme/{id}/planning/recoltes/jour' => [
			'request' => 'planning/harvestDay',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'recoltes', 'jour'],
		],
		'/ferme/{id}/planning/recoltes/jour/{date@date}' => [
			'request' => 'planning/harvestDay',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'recoltes', 'jour', '{date@date}'],
		],
		'/ferme/{id}/planning/recoltes/{week@week}' => [
			'request' => 'planning/harvestWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'recoltes', '{week@week}'],
		],
		'/ferme/{id}/planning/repartir' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'repartir'],
		],
		'/ferme/{id}/planning/repartir/{week@week}' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'repartir', '{week@week}'],
		],
		'/ferme/{id}/planning/semaine' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'semaine'],
		],
		'/ferme/{id}/planning/semaine/{week@week}' => [
			'request' => 'planning/taskWeek',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'semaine', '{week@week}'],
		],
		'/ferme/{id}/planning/temps' => [
			'request' => 'planning/timeDay',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'temps'],
		],
		'/ferme/{id}/planning/temps/{week@week}' => [
			'request' => 'planning/timeDay',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'temps', '{week@week}'],
		],
		'/ferme/{id}/planning/weekly' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'weekly'],
		],
		'/ferme/{id}/planning/weekly/{period}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'weekly', '{period}'],
		],
		'/ferme/{id}/planning/weekly/{period}/{subPeriod}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'weekly', '{period}', '{subPeriod}'],
		],
		'/ferme/{id}/planning/yearly' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'yearly'],
		],
		'/ferme/{id}/planning/yearly/{period}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'yearly', '{period}'],
		],
		'/ferme/{id}/planning/yearly/{period}/{subPeriod}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'planning', 'yearly', '{period}', '{subPeriod}'],
		],
		'/ferme/{id}/previsionnel' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'previsionnel'],
		],
		'/ferme/{id}/previsionnel-realise' => [
			'request' => 'series/forecastSold',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'previsionnel-realise'],
		],
		'/ferme/{id}/previsionnel-realise/{season}' => [
			'request' => 'series/forecastSold',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'previsionnel-realise', '{season}'],
		],
		'/ferme/{id}/previsionnel/{season}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'previsionnel', '{season}'],
		],
		'/ferme/{id}/producteurs' => [
			'request' => 'amap/producer',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs'],
		],
		'/ferme/{id}/producteurs/contrats' => [
			'request' => 'amap/contract',
			'priority' => 1,
			'route' => ['ferme', '{id}', 'producteurs', 'contrats'],
		],
		'/ferme/{id}/producteurs/{producer}' => [
			'request' => 'amap/producer',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/creer' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', 'creer'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/creer/calendrier' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', 'creer', 'calendrier'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', '{contract@int}'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/attente' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', '{contract@int}', 'attente'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/bilan' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', '{contract@int}', 'bilan'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/distributions' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', '{contract@int}', 'distributions'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/inscrire' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', '{contract@int}', 'inscrire'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', '{contract@int}', 'produits'],
		],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/reglages' => [
			'request' => 'amap/contract',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'contrats', '{contract@int}', 'reglages'],
		],
		'/ferme/{id}/producteurs/{producer}/souscriptions/{subscription@int}' => [
			'request' => 'amap/subscription',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'producteurs', '{producer}', 'souscriptions', '{subscription@int}'],
		],
		'/ferme/{id}/produits' => [
			'request' => 'product/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'produits'],
		],
		'/ferme/{id}/referents' => [
			'request' => 'amap/referent',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'referents'],
		],
		'/ferme/{id}/releves-de-prix' => [
			'request' => 'quotation/suggestion',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'releves-de-prix'],
		],
		'/ferme/{id}/releves-de-prix/export' => [
			'request' => 'quotation/pdf',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'releves-de-prix', 'export'],
		],
		'/ferme/{id}/releves-de-prix/methode' => [
			'request' => 'quotation/method',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'releves-de-prix', 'methode'],
		],
		'/ferme/{id}/releves-de-prix/regions' => [
			'request' => 'quotation/region',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'releves-de-prix', 'regions'],
		],
		'/ferme/{id}/releves-de-prix/regions/{area}' => [
			'request' => 'quotation/region',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'releves-de-prix', 'regions', '{area}'],
		],
		'/ferme/{id}/releves-de-prix/resultats' => [
			'request' => 'quotation/result',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'releves-de-prix', 'resultats'],
		],
		'/ferme/{id}/roles' => [
			'request' => 'structure/role',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'roles'],
		],
		'/ferme/{id}/rotation' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'rotation'],
		],
		'/ferme/{id}/rotation/{season}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'rotation', '{season}'],
		],
		'/ferme/{id}/semences-plants' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'semences-plants'],
		],
		'/ferme/{id}/semences-plants/{season}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'semences-plants', '{season}'],
		],
		'/ferme/{id}/series' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'series'],
		],
		'/ferme/{id}/series-3d' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'series-3d'],
		],
		'/ferme/{id}/series-3d/{season}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'series-3d', '{season}'],
		],
		'/ferme/{id}/series/{season}' => [
			'request' => 'series/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'series', '{season}'],
		],
		'/ferme/{id}/stocks' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'stocks'],
		],
		'/ferme/{id}/tableau-de-bord' => [
			'request' => 'amap/dashboard',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'tableau-de-bord'],
		],
		'/ferme/{id}/varietes' => [
			'request' => 'plant/varietyRating',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'varietes'],
		],
		'/ferme/{id}/varietes/criteres' => [
			'request' => 'plant/criterion',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'varietes', 'criteres'],
		],
		'/ferme/{id}/varietes/voter' => [
			'request' => 'plant/varietyRating',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'varietes', 'voter'],
		],
		'/ferme/{id}/ventes' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'ventes'],
		],
		'/ferme/{id}/ventes/particuliers' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'ventes', 'particuliers'],
		],
		'/ferme/{id}/ventes/professionnels' => [
			'request' => 'selling/index',
			'priority' => 5,
			'route' => ['ferme', '{id}', 'ventes', 'professionnels'],
		],
		'/ferme/{structure}/3d/{token}' => [
			'request' => 'map/public',
			'priority' => 5,
			'route' => ['ferme', '{structure}', '3d', '{token}'],
		],
		'/ferme/{structure}/3d/{token}/modele/{id}' => [
			'request' => 'map/public',
			'priority' => 5,
			'route' => ['ferme', '{structure}', '3d', '{token}', 'modele', '{id}'],
		],
		'/ferme/{structure}/espece/{id@int}' => [
			'request' => 'plant/plant',
			'priority' => 5,
			'route' => ['ferme', '{structure}', 'espece', '{id@int}'],
		],
		'/ferme/{structure}/itineraire/{id@int}' => [
			'request' => 'sequence/sequence',
			'priority' => 5,
			'route' => ['ferme', '{structure}', 'itineraire', '{id@int}'],
		],
		'/ferme/{structure}/note/{id}' => [
			'request' => 'note/note',
			'priority' => 5,
			'route' => ['ferme', '{structure}', 'note', '{id}'],
		],
		'/ferme/{structure}/outil/{id@int}' => [
			'request' => 'work/tool',
			'priority' => 5,
			'route' => ['ferme', '{structure}', 'outil', '{id@int}'],
		],
		'/ferme/{structure}/serie/{id@int}' => [
			'request' => 'series/series',
			'priority' => 5,
			'route' => ['ferme', '{structure}', 'serie', '{id@int}'],
		],
		'/formation/date/certificat/{id}' => [
			'request' => 'learning/dateCertificate',
			'priority' => 5,
			'route' => ['formation', 'date', 'certificat', '{id}'],
		],
		'/formation/date/certificats/{id}' => [
			'request' => 'learning/dateCertificate',
			'priority' => 5,
			'route' => ['formation', 'date', 'certificats', '{id}'],
		],
		'/formation/date/feuille/{id}' => [
			'request' => 'learning/dateSheet',
			'priority' => 5,
			'route' => ['formation', 'date', 'feuille', '{id}'],
		],
		'/formation/date/inscription/{id}/attestation' => [
			'request' => 'learning/dateEnrollment',
			'priority' => 5,
			'route' => ['formation', 'date', 'inscription', '{id}', 'attestation'],
		],
		'/formation/date/{id}' => [
			'request' => 'learning/dateEnrollment',
			'priority' => 5,
			'route' => ['formation', 'date', '{id}'],
		],
		'/formation/date/{id}/emargement' => [
			'request' => 'learning/dateEnrollment',
			'priority' => 5,
			'route' => ['formation', 'date', '{id}', 'emargement'],
		],
		'/formation/date/{id}/inscrits' => [
			'request' => 'learning/dateEnrollment',
			'priority' => 5,
			'route' => ['formation', 'date', '{id}', 'inscrits'],
		],
		'/formation/fichier/{id}' => [
			'request' => 'learning/attachment',
			'priority' => 5,
			'route' => ['formation', 'fichier', '{id}'],
		],
		'/formation/lecon/{id}' => [
			'request' => 'learning/lesson',
			'priority' => 5,
			'route' => ['formation', 'lecon', '{id}'],
		],
		'/formation/lecon/{id}/edition' => [
			'request' => 'learning/lesson',
			'priority' => 5,
			'route' => ['formation', 'lecon', '{id}', 'edition'],
		],
		'/formation/module/{token}' => [
			'request' => 'learning/lesson',
			'priority' => 5,
			'route' => ['formation', 'module', '{token}'],
		],
		'/formation/module/{token}/fichier/{id}' => [
			'request' => 'learning/attachment',
			'priority' => 5,
			'route' => ['formation', 'module', '{token}', 'fichier', '{id}'],
		],
		'/formation/module/{token}/lecon/{id}' => [
			'request' => 'learning/lesson',
			'priority' => 5,
			'route' => ['formation', 'module', '{token}', 'lecon', '{id}'],
		],
		'/formation/{id}' => [
			'request' => 'learning/course',
			'priority' => 5,
			'route' => ['formation', '{id}'],
		],
		'/formation/{id}/attestation' => [
			'request' => 'learning/course',
			'priority' => 5,
			'route' => ['formation', '{id}', 'attestation'],
		],
		'/formation/{id}/bilan' => [
			'request' => 'learning/course',
			'priority' => 5,
			'route' => ['formation', '{id}', 'bilan'],
		],
		'/formation/{id}/catalogue' => [
			'request' => 'learning/course',
			'priority' => 5,
			'route' => ['formation', '{id}', 'catalogue'],
		],
		'/formation/{id}/demarrer' => [
			'request' => 'learning/course',
			'priority' => 5,
			'route' => ['formation', '{id}', 'demarrer'],
		],
		'/formation/{id}/edition' => [
			'request' => 'learning/course',
			'priority' => 5,
			'route' => ['formation', '{id}', 'edition'],
		],
		'/formation/{id}/questionnaire' => [
			'request' => 'learning/survey',
			'priority' => 5,
			'route' => ['formation', '{id}', 'questionnaire'],
		],
		'/formation/{id}/suivi' => [
			'request' => 'learning/progress',
			'priority' => 5,
			'route' => ['formation', '{id}', 'suivi'],
		],
		'/formation/{id}/suivi/ferme/{structure@int}' => [
			'request' => 'learning/progress',
			'priority' => 5,
			'route' => ['formation', '{id}', 'suivi', 'ferme', '{structure@int}'],
		],
		'/formation/{id}/suivi/lecon/{lesson@int}' => [
			'request' => 'learning/progress',
			'priority' => 5,
			'route' => ['formation', '{id}', 'suivi', 'lecon', '{lesson@int}'],
		],
		'/formation/{id}/suivi/lecon/{lesson@int}/ferme/{structure@int}' => [
			'request' => 'learning/progress',
			'priority' => 5,
			'route' => ['formation', '{id}', 'suivi', 'lecon', '{lesson@int}', 'ferme', '{structure@int}'],
		],
		'/formation/{id}/suivi/lecon/{lesson@int}/{section@int}' => [
			'request' => 'learning/progress',
			'priority' => 5,
			'route' => ['formation', '{id}', 'suivi', 'lecon', '{lesson@int}', '{section@int}'],
		],
		'/formation/{id}/suivi/{section@int}' => [
			'request' => 'learning/progress',
			'priority' => 5,
			'route' => ['formation', '{id}', 'suivi', '{section@int}'],
		],
		'/formations' => [
			'request' => 'learning/catalog',
			'priority' => 5,
			'route' => ['formations'],
		],
		'/formations/avis' => [
			'request' => 'learning/catalog',
			'priority' => 5,
			'route' => ['formations', 'avis'],
		],
		'/formations/compte' => [
			'request' => 'learning/account',
			'priority' => 5,
			'route' => ['formations', 'compte'],
		],
		'/groupe/{id}' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}'],
		],
		'/groupe/{id}/comparer' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'comparer'],
		],
		'/groupe/{id}/comparer/{section@int}' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'comparer', '{section@int}'],
		],
		'/groupe/{id}/ferme/{producer}' => [
			'request' => 'network/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'ferme', '{producer}'],
		],
		'/groupe/{id}/fermes' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'fermes'],
		],
		'/groupe/{id}/fermes/ecole' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'fermes', 'ecole'],
		],
		'/groupe/{id}/fermes/gerer' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'fermes', 'gerer'],
		],
		'/groupe/{id}/fermes/{section@int}' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'fermes', '{section@int}'],
		],
		'/groupe/{id}/formations' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations'],
		],
		'/groupe/{id}/formations/avis' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'avis'],
		],
		'/groupe/{id}/formations/dates' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'dates'],
		],
		'/groupe/{id}/formations/encadrants' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'encadrants'],
		],
		'/groupe/{id}/formations/inscriptions' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'inscriptions'],
		],
		'/groupe/{id}/formations/integrer' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'integrer'],
		],
		'/groupe/{id}/formations/questionnaire' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'questionnaire'],
		],
		'/groupe/{id}/formations/questionnaire/reponses' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'questionnaire', 'reponses'],
		],
		'/groupe/{id}/formations/questions' => [
			'request' => 'learning/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'formations', 'questions'],
		],
		'/groupe/{id}/maraichage' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'maraichage'],
		],
		'/groupe/{id}/maraichage/{section@int}' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'maraichage', '{section@int}'],
		],
		'/groupe/{id}/membres' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'membres'],
		],
		'/groupe/{id}/membres/fermes' => [
			'request' => 'network/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'membres', 'fermes'],
		],
		'/groupe/{id}/membres/{section@int}' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'membres', '{section@int}'],
		],
		'/groupe/{id}/mes-fermes' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'mes-fermes'],
		],
		'/groupe/{id}/notifications' => [
			'request' => 'notification/notification',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'notifications'],
		],
		'/groupe/{id}/notifications/reglages' => [
			'request' => 'notification/notification',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'notifications', 'reglages'],
		],
		'/groupe/{id}/personne/{person}' => [
			'request' => 'network/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'personne', '{person}'],
		],
		'/groupe/{id}/profil' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'profil'],
		],
		'/groupe/{id}/releves-de-prix' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix'],
		],
		'/groupe/{id}/releves-de-prix/collecte/{collect}' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'collecte', '{collect}'],
		],
		'/groupe/{id}/releves-de-prix/collecte/{collect}/departements' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'collecte', '{collect}', 'departements'],
		],
		'/groupe/{id}/releves-de-prix/collecte/{collect}/fermes/tableur' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'collecte', '{collect}', 'fermes', 'tableur'],
		],
		'/groupe/{id}/releves-de-prix/collecte/{collect}/participants' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'collecte', '{collect}', 'participants'],
		],
		'/groupe/{id}/releves-de-prix/collecte/{collect}/regions' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'collecte', '{collect}', 'regions'],
		],
		'/groupe/{id}/releves-de-prix/collecte/{collect}/regions/{area}' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'collecte', '{collect}', 'regions', '{area}'],
		],
		'/groupe/{id}/releves-de-prix/collecte/{collect}/tableur' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'collecte', '{collect}', 'tableur'],
		],
		'/groupe/{id}/releves-de-prix/cotations' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'cotations'],
		],
		'/groupe/{id}/releves-de-prix/e-mails' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'e-mails'],
		],
		'/groupe/{id}/releves-de-prix/export' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'export'],
		],
		'/groupe/{id}/releves-de-prix/filieres' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'filieres'],
		],
		'/groupe/{id}/releves-de-prix/parametres' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'parametres'],
		],
		'/groupe/{id}/releves-de-prix/reglages' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'reglages'],
		],
		'/groupe/{id}/releves-de-prix/reglages/filieres' => [
			'request' => 'quotation/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'releves-de-prix', 'reglages', 'filieres'],
		],
		'/groupe/{id}/section/{section@int}' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'section', '{section@int}'],
		],
		'/groupe/{id}/sous-groupes' => [
			'request' => 'structure/community',
			'priority' => 5,
			'route' => ['groupe', '{id}', 'sous-groupes'],
		],
		'/historique' => [
			'request' => 'securing/log',
			'priority' => 5,
			'route' => ['historique'],
		],
		'/hors-demo' => [
			'request' => 'main/demo',
			'priority' => 5,
			'route' => ['hors-demo'],
		],
		'/immobilisation/{id}' => [
			'request' => 'asset/index',
			'priority' => 5,
			'route' => ['immobilisation', '{id}'],
		],
		'/inscription' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription'],
		],
		'/inscription/accompagnement' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'accompagnement'],
		],
		'/inscription/client' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'client'],
		],
		'/inscription/formation' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'formation'],
		],
		'/inscription/producteur' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'producteur'],
		],
		'/invitation' => [
			'request' => 'structure/invite',
			'priority' => 5,
			'route' => ['invitation'],
		],
		'/journal/livre-journal' => [
			'request' => 'journal/operations',
			'priority' => 5,
			'route' => ['journal', 'livre-journal'],
		],
		'/journal/operation/' => [
			'request' => 'journal/operation',
			'priority' => 5,
			'route' => ['journal', 'operation'],
		],
		'/mail/campaign:get' => [
			'request' => 'selling/campaign',
			'priority' => 5,
			'route' => ['mail', 'campaign:get'],
		],
		'/mail/verify:check' => [
			'request' => 'user/verify',
			'priority' => 5,
			'route' => ['mail', 'verify:check'],
		],
		'/mercuriale' => [
			'request' => 'quotation/public',
			'priority' => 5,
			'route' => ['mercuriale'],
		],
		'/mes-commandes' => [
			'request' => 'main/index',
			'priority' => 5,
			'route' => ['mes-commandes'],
		],
		'/mes-formations' => [
			'request' => 'learning/mine',
			'priority' => 5,
			'route' => ['mes-formations'],
		],
		'/minify/{version}/{filename}' => [
			'request' => 'dev/minify',
			'priority' => 5,
			'route' => ['minify', '{version}', '{filename}'],
		],
		'/optIn/{structure}/{checksum}' => [
			'request' => 'mail/contact',
			'priority' => 5,
			'route' => ['optIn', '{structure}', '{checksum}'],
		],
		'/paiement' => [
			'request' => 'payment/public',
			'priority' => 5,
			'route' => ['paiement'],
		],
		'/pdf/{id}' => [
			'request' => 'selling/pdf',
			'priority' => 5,
			'route' => ['pdf', '{id}'],
		],
		'/presentation/invitation' => [
			'request' => 'main/index',
			'priority' => 5,
			'route' => ['presentation', 'invitation'],
		],
		'/produit/{id}' => [
			'request' => 'product/product',
			'priority' => 5,
			'route' => ['produit', '{id}'],
		],
		'/public/:404' => [
			'request' => 'website/public',
			'priority' => 5,
			'route' => ['public', ':404'],
		],
		'/public/robots.txt' => [
			'request' => 'website/public',
			'priority' => 1,
			'route' => ['public', 'robots.txt'],
		],
		'/public/{domain}' => [
			'request' => 'website/public',
			'priority' => 5,
			'route' => ['public', '{domain}'],
		],
		'/public/{domain}/' => [
			'request' => 'website/public',
			'priority' => 5,
			'route' => ['public', '{domain}'],
		],
		'/public/{domain}/:test' => [
			'request' => 'website/public',
			'priority' => 5,
			'route' => ['public', '{domain}', ':test'],
		],
		'/public/{domain}/robots.txt' => [
			'request' => 'website/public',
			'priority' => 1,
			'route' => ['public', '{domain}', 'robots.txt'],
		],
		'/public/{domain}/sitemap.xml' => [
			'request' => 'website/public',
			'priority' => 1,
			'route' => ['public', '{domain}', 'sitemap.xml'],
		],
		'/public/{domain}/{destination}' => [
			'request' => 'website/public',
			'priority' => 5,
			'route' => ['public', '{domain}', '{destination}'],
		],
		'/releves-de-prix' => [
			'request' => 'quotation/public',
			'priority' => 5,
			'route' => ['releves-de-prix'],
		],
		'/releves-de-prix/contribuer' => [
			'request' => 'quotation/contribute',
			'priority' => 5,
			'route' => ['releves-de-prix', 'contribuer'],
		],
		'/releves-de-prix/rappel/{structure}/{checksum}' => [
			'request' => 'quotation/suggestion',
			'priority' => 5,
			'route' => ['releves-de-prix', 'rappel', '{structure}', '{checksum}'],
		],
		'/releves-de-prix/reseau/{community}' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['releves-de-prix', 'reseau', '{community}'],
		],
		'/releves-de-prix/reseau/{community}/invitation/{invitation}' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['releves-de-prix', 'reseau', '{community}', 'invitation', '{invitation}'],
		],
		'/releves-de-prix/reseau/{community}/reponse/{response}' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['releves-de-prix', 'reseau', '{community}', 'reponse', '{response}'],
		],
		'/reseau/' => [
			'request' => 'structure/communityAddress',
			'priority' => 5,
			'route' => ['reseau'],
		],
		'/reseau/embed-learning.js' => [
			'request' => 'learning/public',
			'priority' => 1,
			'route' => ['reseau', 'embed-learning.js'],
		],
		'/reseau/robots.txt' => [
			'request' => 'structure/communityAddress',
			'priority' => 1,
			'route' => ['reseau', 'robots.txt'],
		],
		'/reseau/{fqn}' => [
			'request' => 'structure/communityAddress',
			'priority' => 5,
			'route' => ['reseau', '{fqn}'],
		],
		'/reseau/{fqn}/diagnostic' => [
			'request' => 'learning/diagnostic',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'diagnostic'],
		],
		'/reseau/{fqn}/diagnostic/echange' => [
			'request' => 'learning/diagnostic',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'diagnostic', 'echange'],
		],
		'/reseau/{fqn}/diagnostic/resultat' => [
			'request' => 'learning/diagnostic',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'diagnostic', 'resultat'],
		],
		'/reseau/{fqn}/faq' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'faq'],
		],
		'/reseau/{fqn}/formations' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'formations'],
		],
		'/reseau/{fqn}/formations/{date}' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'formations', '{date}'],
		],
		'/reseau/{fqn}/formations/{date}/:side' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'formations', '{date}', ':side'],
		],
		'/reseau/{fqn}/inscription/{token}' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}'],
		],
		'/reseau/{fqn}/inscription/{token}/attestation' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', 'attestation'],
		],
		'/reseau/{fqn}/inscription/{token}/avis' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', 'avis'],
		],
		'/reseau/{fqn}/inscription/{token}/questionnaire' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', 'questionnaire'],
		],
		'/reseau/{fqn}/releves-de-prix' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'releves-de-prix'],
		],
		'/reseau/{fqn}/releves-de-prix/invitation/{invitation}' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'releves-de-prix', 'invitation', '{invitation}'],
		],
		'/reseau/{fqn}/releves-de-prix/reponse/{response}' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'releves-de-prix', 'reponse', '{response}'],
		],
		'/reseau/{fqn}/releves-de-prix/{hash}' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'releves-de-prix', '{hash}'],
		],
		'/robots.txt' => [
			'request' => 'main/seo',
			'priority' => 5,
			'route' => ['robots.txt'],
		],
		'/shop/public/' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public'],
		],
		'/shop/public/audit' => [
			'request' => 'shop/audit',
			'priority' => 1,
			'route' => ['shop', 'public', 'audit'],
		],
		'/shop/public/embed-full.js' => [
			'request' => 'shop/public',
			'priority' => 1,
			'route' => ['shop', 'public', 'embed-full.js'],
		],
		'/shop/public/embed-limited.js' => [
			'request' => 'shop/public',
			'priority' => 1,
			'route' => ['shop', 'public', 'embed-limited.js'],
		],
		'/shop/public/robots.txt' => [
			'request' => 'shop/public',
			'priority' => 1,
			'route' => ['shop', 'public', 'robots.txt'],
		],
		'/shop/public/{fqn}' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}'],
		],
		'/shop/public/{fqn}/abonnement/{offer}' => [
			'request' => 'pass/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', 'abonnement', '{offer}'],
		],
		'/shop/public/{fqn}/abonnement/{offer}/confirmation' => [
			'request' => 'pass/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', 'abonnement', '{offer}', 'confirmation'],
		],
		'/shop/public/{fqn}/abonnement/{offer}/paiement' => [
			'request' => 'pass/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', 'abonnement', '{offer}', 'paiement'],
		],
		'/shop/public/{fqn}/{date}' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}'],
		],
		'/shop/public/{fqn}/{date}/carte' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', 'carte'],
		],
		'/shop/public/{fqn}/{date}/confirmation' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', 'confirmation'],
		],
		'/shop/public/{fqn}/{date}/paiement' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', 'paiement'],
		],
		'/shop/public/{fqn}/{date}/panier' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', 'panier'],
		],
		'/shop/public/{fqn}:conditions' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}:conditions'],
		],
		'/shop/public/{fqn}:dates' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}:dates'],
		],
		'/sitemap.xml' => [
			'request' => 'main/sitemap',
			'priority' => 5,
			'route' => ['sitemap.xml'],
		],
		'/tutoriels' => [
			'request' => 'learning/tutorial',
			'priority' => 5,
			'route' => ['tutoriels'],
		],
		'/user/avatar/modele/{id}' => [
			'request' => 'user/avatarUpload',
			'priority' => 5,
			'route' => ['user', 'avatar', 'modele', '{id}'],
		],
		'/vente/{id}' => [
			'request' => 'selling/sale',
			'priority' => 5,
			'route' => ['vente', '{id}'],
		],
		'/vente/{id}/ardoise' => [
			'request' => 'selling/composition',
			'priority' => 5,
			'route' => ['vente', '{id}', 'ardoise'],
		],
		'/vente/{id}/ardoise:pdf' => [
			'request' => 'selling/composition',
			'priority' => 5,
			'route' => ['vente', '{id}', 'ardoise:pdf'],
		],
		'/vente/{id}/facture-origine' => [
			'request' => 'selling/pdf',
			'priority' => 5,
			'route' => ['vente', '{id}', 'facture-origine'],
		],
		'/vente/{id}/justificatif' => [
			'request' => 'selling/pdf',
			'priority' => 5,
			'route' => ['vente', '{id}', 'justificatif'],
		],
		'/vente/{id}/marche' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['vente', '{id}', 'marche'],
		],
		'/vente/{id}/marche/articles' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['vente', '{id}', 'marche', 'articles'],
		],
		'/vente/{id}/marche/configuration' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['vente', '{id}', 'marche', 'configuration'],
		],
		'/vente/{id}/marche/encours/{subId}' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['vente', '{id}', 'marche', 'encours', '{subId}'],
		],
		'/vente/{id}/marche/postes' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['vente', '{id}', 'marche', 'postes'],
		],
		'/vente/{id}/marche/vente/{subId}' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['vente', '{id}', 'marche', 'vente', '{subId}'],
		],
		'/vente/{id}/marche/ventes' => [
			'request' => 'selling/market',
			'priority' => 5,
			'route' => ['vente', '{id}', 'marche', 'ventes'],
		],
	],
	'HEAD' => [
	],
	'POST' => [
		'/@/invoicing/invoicing:doUpdatePaymentCollection' => [
			'request' => 'invoicing/invoicing',
			'priority' => 5,
			'route' => ['@', 'invoicing', 'invoicing:doUpdatePaymentCollection'],
		],
		'/@/journal/comptes-de-tiers:doLetter' => [
			'request' => 'journal/thirdPartyBalance',
			'priority' => 5,
			'route' => ['@', 'journal', 'comptes-de-tiers:doLetter'],
		],
		'/@/journal/comptes-de-tiers:doUnletter' => [
			'request' => 'journal/thirdPartyBalance',
			'priority' => 5,
			'route' => ['@', 'journal', 'comptes-de-tiers:doUnletter'],
		],
		'/@/journal/journalCode:doAccounts' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:doAccounts'],
		],
		'/@/journal/journalCode:doCreate' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:doCreate'],
		],
		'/@/journal/journalCode:doDelete' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:doDelete'],
		],
		'/@/journal/journalCode:doUpdateDocumentNumberAuto' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:doUpdateDocumentNumberAuto'],
		],
		'/@/journal/journalCode:doUpdateIsBilan' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:doUpdateIsBilan'],
		],
		'/@/journal/journalCode:doUpdateIsDisplayed' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:doUpdateIsDisplayed'],
		],
		'/@/journal/journalCode:doUpdateIsReversable' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@', 'journal', 'journalCode:doUpdateIsReversable'],
		],
		'/@/justificatifs:doAttachBatch' => [
			'request' => 'proof/index',
			'priority' => 5,
			'route' => ['@', 'justificatifs:doAttachBatch'],
		],
		'/@/justificatifs:doUpdateFolderBatch' => [
			'request' => 'proof/index',
			'priority' => 5,
			'route' => ['@', 'justificatifs:doUpdateFolderBatch'],
		],
		'/@/liasse-fiscale:doCreateAssociate' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doCreateAssociate'],
		],
		'/@/liasse-fiscale:doCreateDeposit' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doCreateDeposit'],
		],
		'/@/liasse-fiscale:doCreateLine' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doCreateLine'],
		],
		'/@/liasse-fiscale:doCreateSubsidiary' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doCreateSubsidiary'],
		],
		'/@/liasse-fiscale:doDeleteAssociate' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doDeleteAssociate'],
		],
		'/@/liasse-fiscale:doDeleteLine' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doDeleteLine'],
		],
		'/@/liasse-fiscale:doDeleteSubsidiary' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doDeleteSubsidiary'],
		],
		'/@/liasse-fiscale:doUpdateAncillary' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateAncillary'],
		],
		'/@/liasse-fiscale:doUpdateAssociate' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateAssociate'],
		],
		'/@/liasse-fiscale:doUpdateCase' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateCase'],
		],
		'/@/liasse-fiscale:doUpdateDeferred' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateDeferred'],
		],
		'/@/liasse-fiscale:doUpdateDeposit' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateDeposit'],
		],
		'/@/liasse-fiscale:doUpdateGate' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateGate'],
		],
		'/@/liasse-fiscale:doUpdateLine' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateLine'],
		],
		'/@/liasse-fiscale:doUpdatePartner' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdatePartner'],
		],
		'/@/liasse-fiscale:doUpdatePrecomputedLine' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdatePrecomputedLine'],
		],
		'/@/liasse-fiscale:doUpdateProvision' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateProvision'],
		],
		'/@/liasse-fiscale:doUpdateShare' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateShare'],
		],
		'/@/liasse-fiscale:doUpdateSubsidiary' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateSubsidiary'],
		],
		'/@/liasse-fiscale:doUpdateTitleEntry' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doUpdateTitleEntry'],
		],
		'/@/liasse-fiscale:doWithdrawDeposit' => [
			'request' => 'taxReturn/index',
			'priority' => 5,
			'route' => ['@', 'liasse-fiscale:doWithdrawDeposit'],
		],
		'/@module/account/Account/doQuick' => [
			'request' => 'account/index',
			'priority' => 5,
			'route' => ['@module', 'account', 'Account', 'doQuick'],
		],
		'/@module/account/Account/quick' => [
			'request' => 'account/index',
			'priority' => 5,
			'route' => ['@module', 'account', 'Account', 'quick'],
		],
		'/@module/amap/SubscriptionPayment/doQuick' => [
			'request' => 'amap/subscriptionPayment',
			'priority' => 5,
			'route' => ['@module', 'amap', 'SubscriptionPayment', 'doQuick'],
		],
		'/@module/amap/SubscriptionPayment/quick' => [
			'request' => 'amap/subscriptionPayment',
			'priority' => 5,
			'route' => ['@module', 'amap', 'SubscriptionPayment', 'quick'],
		],
		'/@module/asset/Asset/doQuick' => [
			'request' => 'asset/index',
			'priority' => 5,
			'route' => ['@module', 'asset', 'Asset', 'doQuick'],
		],
		'/@module/asset/Asset/quick' => [
			'request' => 'asset/index',
			'priority' => 5,
			'route' => ['@module', 'asset', 'Asset', 'quick'],
		],
		'/@module/asset/Expense/doQuick' => [
			'request' => 'asset/expense',
			'priority' => 5,
			'route' => ['@module', 'asset', 'Expense', 'doQuick'],
		],
		'/@module/asset/Expense/quick' => [
			'request' => 'asset/expense',
			'priority' => 5,
			'route' => ['@module', 'asset', 'Expense', 'quick'],
		],
		'/@module/bank/BankAccount/doQuick' => [
			'request' => 'bank/account',
			'priority' => 5,
			'route' => ['@module', 'bank', 'BankAccount', 'doQuick'],
		],
		'/@module/bank/BankAccount/quick' => [
			'request' => 'bank/account',
			'priority' => 5,
			'route' => ['@module', 'bank', 'BankAccount', 'quick'],
		],
		'/@module/bank/Cashflow/doQuick' => [
			'request' => 'bank/cashflow',
			'priority' => 5,
			'route' => ['@module', 'bank', 'Cashflow', 'doQuick'],
		],
		'/@module/bank/Cashflow/quick' => [
			'request' => 'bank/cashflow',
			'priority' => 5,
			'route' => ['@module', 'bank', 'Cashflow', 'quick'],
		],
		'/@module/catalog/Offer/doQuick' => [
			'request' => 'catalog/offer',
			'priority' => 5,
			'route' => ['@module', 'catalog', 'Offer', 'doQuick'],
		],
		'/@module/catalog/Offer/quick' => [
			'request' => 'catalog/offer',
			'priority' => 5,
			'route' => ['@module', 'catalog', 'Offer', 'quick'],
		],
		'/@module/external/Document/doQuick' => [
			'request' => 'external/document',
			'priority' => 5,
			'route' => ['@module', 'external', 'Document', 'doQuick'],
		],
		'/@module/external/Document/quick' => [
			'request' => 'external/document',
			'priority' => 5,
			'route' => ['@module', 'external', 'Document', 'quick'],
		],
		'/@module/invoicing/Line/doQuick' => [
			'request' => 'invoicing/line',
			'priority' => 5,
			'route' => ['@module', 'invoicing', 'Line', 'doQuick'],
		],
		'/@module/invoicing/Line/quick' => [
			'request' => 'invoicing/line',
			'priority' => 5,
			'route' => ['@module', 'invoicing', 'Line', 'quick'],
		],
		'/@module/journal/JournalCode/doQuick' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@module', 'journal', 'JournalCode', 'doQuick'],
		],
		'/@module/journal/JournalCode/quick' => [
			'request' => 'journal/journalCode',
			'priority' => 5,
			'route' => ['@module', 'journal', 'JournalCode', 'quick'],
		],
		'/@module/journal/Operation/doQuick' => [
			'request' => 'journal/operation',
			'priority' => 5,
			'route' => ['@module', 'journal', 'Operation', 'doQuick'],
		],
		'/@module/journal/Operation/quick' => [
			'request' => 'journal/operation',
			'priority' => 5,
			'route' => ['@module', 'journal', 'Operation', 'quick'],
		],
		'/@module/journal/Pattern/doQuick' => [
			'request' => 'journal/pattern',
			'priority' => 5,
			'route' => ['@module', 'journal', 'Pattern', 'doQuick'],
		],
		'/@module/journal/Pattern/quick' => [
			'request' => 'journal/pattern',
			'priority' => 5,
			'route' => ['@module', 'journal', 'Pattern', 'quick'],
		],
		'/@module/learning/Date/doQuick' => [
			'request' => 'learning/date',
			'priority' => 5,
			'route' => ['@module', 'learning', 'Date', 'doQuick'],
		],
		'/@module/learning/Date/quick' => [
			'request' => 'learning/date',
			'priority' => 5,
			'route' => ['@module', 'learning', 'Date', 'quick'],
		],
		'/@module/learning/DateEnrollment/doQuick' => [
			'request' => 'learning/dateEnrollment',
			'priority' => 5,
			'route' => ['@module', 'learning', 'DateEnrollment', 'doQuick'],
		],
		'/@module/learning/DateEnrollment/quick' => [
			'request' => 'learning/dateEnrollment',
			'priority' => 5,
			'route' => ['@module', 'learning', 'DateEnrollment', 'quick'],
		],
		'/@module/learning/Lesson/doQuick' => [
			'request' => 'learning/lesson',
			'priority' => 5,
			'route' => ['@module', 'learning', 'Lesson', 'doQuick'],
		],
		'/@module/learning/Lesson/quick' => [
			'request' => 'learning/lesson',
			'priority' => 5,
			'route' => ['@module', 'learning', 'Lesson', 'quick'],
		],
		'/@module/map/Bed/doQuick' => [
			'request' => 'map/bed',
			'priority' => 5,
			'route' => ['@module', 'map', 'Bed', 'doQuick'],
		],
		'/@module/map/Bed/quick' => [
			'request' => 'map/bed',
			'priority' => 5,
			'route' => ['@module', 'map', 'Bed', 'quick'],
		],
		'/@module/payment/Payment/doQuick' => [
			'request' => 'payment/payment',
			'priority' => 5,
			'route' => ['@module', 'payment', 'Payment', 'doQuick'],
		],
		'/@module/payment/Payment/quick' => [
			'request' => 'payment/payment',
			'priority' => 5,
			'route' => ['@module', 'payment', 'Payment', 'quick'],
		],
		'/@module/plant/Variety/doQuick' => [
			'request' => 'plant/variety',
			'priority' => 5,
			'route' => ['@module', 'plant', 'Variety', 'doQuick'],
		],
		'/@module/plant/Variety/quick' => [
			'request' => 'plant/variety',
			'priority' => 5,
			'route' => ['@module', 'plant', 'Variety', 'quick'],
		],
		'/@module/product/Product/doQuick' => [
			'request' => 'product/product',
			'priority' => 5,
			'route' => ['@module', 'product', 'Product', 'doQuick'],
		],
		'/@module/product/Product/quick' => [
			'request' => 'product/product',
			'priority' => 5,
			'route' => ['@module', 'product', 'Product', 'quick'],
		],
		'/@module/product/Unit/doQuick' => [
			'request' => 'product/unit',
			'priority' => 5,
			'route' => ['@module', 'product', 'Unit', 'doQuick'],
		],
		'/@module/product/Unit/quick' => [
			'request' => 'product/unit',
			'priority' => 5,
			'route' => ['@module', 'product', 'Unit', 'quick'],
		],
		'/@module/proof/Proof/doQuick' => [
			'request' => 'proof/proof',
			'priority' => 5,
			'route' => ['@module', 'proof', 'Proof', 'doQuick'],
		],
		'/@module/proof/Proof/quick' => [
			'request' => 'proof/proof',
			'priority' => 5,
			'route' => ['@module', 'proof', 'Proof', 'quick'],
		],
		'/@module/selling/Customer/doQuick' => [
			'request' => 'selling/customer',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Customer', 'doQuick'],
		],
		'/@module/selling/Customer/quick' => [
			'request' => 'selling/customer',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Customer', 'quick'],
		],
		'/@module/selling/Grid/doQuick' => [
			'request' => 'selling/grid',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Grid', 'doQuick'],
		],
		'/@module/selling/Grid/quick' => [
			'request' => 'selling/grid',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Grid', 'quick'],
		],
		'/@module/selling/Invoice/doQuick' => [
			'request' => 'selling/invoice',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Invoice', 'doQuick'],
		],
		'/@module/selling/Invoice/quick' => [
			'request' => 'selling/invoice',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Invoice', 'quick'],
		],
		'/@module/selling/Item/doQuick' => [
			'request' => 'selling/item',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Item', 'doQuick'],
		],
		'/@module/selling/Item/quick' => [
			'request' => 'selling/item',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Item', 'quick'],
		],
		'/@module/selling/Sale/doQuick' => [
			'request' => 'selling/sale',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Sale', 'doQuick'],
		],
		'/@module/selling/Sale/quick' => [
			'request' => 'selling/sale',
			'priority' => 5,
			'route' => ['@module', 'selling', 'Sale', 'quick'],
		],
		'/@module/sequence/Crop/doQuick' => [
			'request' => 'sequence/crop',
			'priority' => 5,
			'route' => ['@module', 'sequence', 'Crop', 'doQuick'],
		],
		'/@module/sequence/Crop/quick' => [
			'request' => 'sequence/crop',
			'priority' => 5,
			'route' => ['@module', 'sequence', 'Crop', 'quick'],
		],
		'/@module/sequence/Sequence/doQuick' => [
			'request' => 'sequence/sequence',
			'priority' => 5,
			'route' => ['@module', 'sequence', 'Sequence', 'doQuick'],
		],
		'/@module/sequence/Sequence/quick' => [
			'request' => 'sequence/sequence',
			'priority' => 5,
			'route' => ['@module', 'sequence', 'Sequence', 'quick'],
		],
		'/@module/series/Cultivation/doQuick' => [
			'request' => 'series/cultivation',
			'priority' => 5,
			'route' => ['@module', 'series', 'Cultivation', 'doQuick'],
		],
		'/@module/series/Cultivation/quick' => [
			'request' => 'series/cultivation',
			'priority' => 5,
			'route' => ['@module', 'series', 'Cultivation', 'quick'],
		],
		'/@module/series/Series/doQuick' => [
			'request' => 'series/series',
			'priority' => 5,
			'route' => ['@module', 'series', 'Series', 'doQuick'],
		],
		'/@module/series/Series/quick' => [
			'request' => 'series/series',
			'priority' => 5,
			'route' => ['@module', 'series', 'Series', 'quick'],
		],
		'/@module/series/Task/doQuick' => [
			'request' => 'series/task',
			'priority' => 5,
			'route' => ['@module', 'series', 'Task', 'doQuick'],
		],
		'/@module/series/Task/quick' => [
			'request' => 'series/task',
			'priority' => 5,
			'route' => ['@module', 'series', 'Task', 'quick'],
		],
		'/@module/shop/Department/doQuick' => [
			'request' => 'shop/department',
			'priority' => 5,
			'route' => ['@module', 'shop', 'Department', 'doQuick'],
		],
		'/@module/shop/Department/quick' => [
			'request' => 'shop/department',
			'priority' => 5,
			'route' => ['@module', 'shop', 'Department', 'quick'],
		],
		'/@module/shop/Share/doQuick' => [
			'request' => 'shop/share',
			'priority' => 5,
			'route' => ['@module', 'shop', 'Share', 'doQuick'],
		],
		'/@module/shop/Share/quick' => [
			'request' => 'shop/share',
			'priority' => 5,
			'route' => ['@module', 'shop', 'Share', 'quick'],
		],
		'/@module/structure/Member/doQuick' => [
			'request' => 'structure/member',
			'priority' => 5,
			'route' => ['@module', 'structure', 'Member', 'doQuick'],
		],
		'/@module/structure/Member/quick' => [
			'request' => 'structure/member',
			'priority' => 5,
			'route' => ['@module', 'structure', 'Member', 'quick'],
		],
		'/@module/thirdParty/ThirdParty/doQuick' => [
			'request' => 'thirdParty/index',
			'priority' => 5,
			'route' => ['@module', 'thirdParty', 'ThirdParty', 'doQuick'],
		],
		'/@module/thirdParty/ThirdParty/quick' => [
			'request' => 'thirdParty/index',
			'priority' => 5,
			'route' => ['@module', 'thirdParty', 'ThirdParty', 'quick'],
		],
		'/@module/toolbox/CompositionLine/doQuick' => [
			'request' => 'toolbox/compositionLine',
			'priority' => 5,
			'route' => ['@module', 'toolbox', 'CompositionLine', 'doQuick'],
		],
		'/@module/toolbox/CompositionLine/quick' => [
			'request' => 'toolbox/compositionLine',
			'priority' => 5,
			'route' => ['@module', 'toolbox', 'CompositionLine', 'quick'],
		],
		'/@module/toolbox/CompositionSpecies/doQuick' => [
			'request' => 'toolbox/compositionSpecies',
			'priority' => 5,
			'route' => ['@module', 'toolbox', 'CompositionSpecies', 'doQuick'],
		],
		'/@module/toolbox/CompositionSpecies/quick' => [
			'request' => 'toolbox/compositionSpecies',
			'priority' => 5,
			'route' => ['@module', 'toolbox', 'CompositionSpecies', 'quick'],
		],
		'/@module/website/Menu/doQuick' => [
			'request' => 'website/menu',
			'priority' => 5,
			'route' => ['@module', 'website', 'Menu', 'doQuick'],
		],
		'/@module/website/Menu/quick' => [
			'request' => 'website/menu',
			'priority' => 5,
			'route' => ['@module', 'website', 'Menu', 'quick'],
		],
		'/@module/website/News/doQuick' => [
			'request' => 'website/news',
			'priority' => 5,
			'route' => ['@module', 'website', 'News', 'doQuick'],
		],
		'/@module/website/News/quick' => [
			'request' => 'website/news',
			'priority' => 5,
			'route' => ['@module', 'website', 'News', 'quick'],
		],
		'/@module/work/Method/doQuick' => [
			'request' => 'work/method',
			'priority' => 5,
			'route' => ['@module', 'work', 'Method', 'doQuick'],
		],
		'/@module/work/Method/quick' => [
			'request' => 'work/method',
			'priority' => 5,
			'route' => ['@module', 'work', 'Method', 'quick'],
		],
		'/@module/work/Supplier/doQuick' => [
			'request' => 'work/supplier',
			'priority' => 5,
			'route' => ['@module', 'work', 'Supplier', 'doQuick'],
		],
		'/@module/work/Supplier/quick' => [
			'request' => 'work/supplier',
			'priority' => 5,
			'route' => ['@module', 'work', 'Supplier', 'quick'],
		],
		'/@module/work/Tool/doQuick' => [
			'request' => 'work/tool',
			'priority' => 5,
			'route' => ['@module', 'work', 'Tool', 'doQuick'],
		],
		'/@module/work/Tool/quick' => [
			'request' => 'work/tool',
			'priority' => 5,
			'route' => ['@module', 'work', 'Tool', 'quick'],
		],
		'/amap/{id@int}/adherer/:doCreate' => [
			'request' => 'amap/membershipRequest',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'adherer', ':doCreate'],
		],
		'/amap/{id@int}/adherer/:doResend' => [
			'request' => 'amap/membershipRequest',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'adherer', ':doResend'],
		],
		'/amap/{id@int}/partager/:doAccept' => [
			'request' => 'amap/subscriptionInvitation',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'partager', ':doAccept'],
		],
		'/amap/{id@int}/partager/:doAsk' => [
			'request' => 'amap/subscriptionInvitation',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'partager', ':doAsk'],
		],
		'/amap/{id@int}/partager/:doDecline' => [
			'request' => 'amap/subscriptionInvitation',
			'priority' => 5,
			'route' => ['amap', '{id@int}', 'partager', ':doDecline'],
		],
		'/api/catalog/offers' => [
			'request' => 'catalog/catalog',
			'priority' => 5,
			'route' => ['api', 'catalog', 'offers'],
		],
		'/api/oauth/authorize' => [
			'request' => 'api/authorize',
			'priority' => 5,
			'route' => ['api', 'oauth', 'authorize'],
		],
		'/api/oauth/revoke' => [
			'request' => 'api/token',
			'priority' => 5,
			'route' => ['api', 'oauth', 'revoke'],
		],
		'/api/oauth/token' => [
			'request' => 'api/token',
			'priority' => 5,
			'route' => ['api', 'oauth', 'token'],
		],
		'/banque/imports:doImport' => [
			'request' => 'bank/import',
			'priority' => 5,
			'route' => ['banque', 'imports:doImport'],
		],
		'/commande/{id}/carte/:doCreateSetup' => [
			'request' => 'pass/card',
			'priority' => 5,
			'route' => ['commande', '{id}', 'carte', ':doCreateSetup'],
		],
		'/commande/{id}/carte/:doSaveCard' => [
			'request' => 'pass/card',
			'priority' => 5,
			'route' => ['commande', '{id}', 'carte', ':doSaveCard'],
		],
		'/commande/{id}/carte/:doStopCard' => [
			'request' => 'pass/card',
			'priority' => 5,
			'route' => ['commande', '{id}', 'carte', ':doStopCard'],
		],
		'/fees/doAssign' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'doAssign'],
		],
		'/fees/doCompleteFromDirectory' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'doCompleteFromDirectory'],
		],
		'/fees/doDeclare' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'doDeclare'],
		],
		'/fees/doReopen' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'doReopen'],
		],
		'/fees/doUnassign' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'doUnassign'],
		],
		'/fees/doUpdateAmount' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'doUpdateAmount'],
		],
		'/fees/doUpdateDsn' => [
			'request' => 'fees/fees',
			'priority' => 5,
			'route' => ['fees', 'doUpdateDsn'],
		],
		'/inscription' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription'],
		],
		'/inscription/accompagnement' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'accompagnement'],
		],
		'/inscription/client' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'client'],
		],
		'/inscription/formation' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'formation'],
		],
		'/inscription/producteur' => [
			'request' => 'user/signUp',
			'priority' => 5,
			'route' => ['inscription', 'producteur'],
		],
		'/public/{domain}/:doContact' => [
			'request' => 'website/public',
			'priority' => 5,
			'route' => ['public', '{domain}', ':doContact'],
		],
		'/public/{domain}/:doNewsletter' => [
			'request' => 'website/public',
			'priority' => 5,
			'route' => ['public', '{domain}', ':doNewsletter'],
		],
		'/public/{domain}/customize' => [
			'request' => 'website/public',
			'priority' => 1,
			'route' => ['public', '{domain}', 'customize'],
		],
		'/reseau/{fqn}/diagnostic/:doStep' => [
			'request' => 'learning/diagnostic',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'diagnostic', ':doStep'],
		],
		'/reseau/{fqn}/diagnostic/echange/:doCall' => [
			'request' => 'learning/diagnostic',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'diagnostic', 'echange', ':doCall'],
		],
		'/reseau/{fqn}/formations/{date}/:doCancel' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'formations', '{date}', ':doCancel'],
		],
		'/reseau/{fqn}/formations/{date}/:doCreate' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'formations', '{date}', ':doCreate'],
		],
		'/reseau/{fqn}/inscription/{token}/:doCancel' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', ':doCancel'],
		],
		'/reseau/{fqn}/inscription/{token}/:doCommit' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', ':doCommit'],
		],
		'/reseau/{fqn}/inscription/{token}/:doLevel' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', ':doLevel'],
		],
		'/reseau/{fqn}/inscription/{token}/:doPay' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', ':doPay'],
		],
		'/reseau/{fqn}/inscription/{token}/avis/:doDelete' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', 'avis', ':doDelete'],
		],
		'/reseau/{fqn}/inscription/{token}/avis/:doReview' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', 'avis', ':doReview'],
		],
		'/reseau/{fqn}/inscription/{token}/questionnaire/:doSurvey' => [
			'request' => 'learning/public',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'inscription', '{token}', 'questionnaire', ':doSurvey'],
		],
		'/reseau/{fqn}/releves-de-prix:doJoin' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'releves-de-prix:doJoin'],
		],
		'/reseau/{fqn}/releves-de-prix:doPrices' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'releves-de-prix:doPrices'],
		],
		'/reseau/{fqn}/releves-de-prix:doStructure' => [
			'request' => 'quotation/response',
			'priority' => 5,
			'route' => ['reseau', '{fqn}', 'releves-de-prix:doStructure'],
		],
		'/shop/public/customize' => [
			'request' => 'shop/public',
			'priority' => 1,
			'route' => ['shop', 'public', 'customize'],
		],
		'/shop/public/{fqn}/abonnement/{offer}:doCancel' => [
			'request' => 'pass/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', 'abonnement', '{offer}:doCancel'],
		],
		'/shop/public/{fqn}/abonnement/{offer}:doCreate' => [
			'request' => 'pass/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', 'abonnement', '{offer}:doCreate'],
		],
		'/shop/public/{fqn}/abonnement/{offer}:doCreatePayment' => [
			'request' => 'pass/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', 'abonnement', '{offer}:doCreatePayment'],
		],
		'/shop/public/{fqn}/{date}/:doCancelCustomer' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doCancelCustomer'],
		],
		'/shop/public/{fqn}/{date}/:doCreatePayment' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doCreatePayment'],
		],
		'/shop/public/{fqn}/{date}/:doCreateSale' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doCreateSale'],
		],
		'/shop/public/{fqn}/{date}/:doSharedCardCharge' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doSharedCardCharge'],
		],
		'/shop/public/{fqn}/{date}/:doSharedCardSetup' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doSharedCardSetup'],
		],
		'/shop/public/{fqn}/{date}/:doUpdateAddress' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doUpdateAddress'],
		],
		'/shop/public/{fqn}/{date}/:doUpdatePayment' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doUpdatePayment'],
		],
		'/shop/public/{fqn}/{date}/:doUpdatePhone' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doUpdatePhone'],
		],
		'/shop/public/{fqn}/{date}/:doUpdateSale' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':doUpdateSale'],
		],
		'/shop/public/{fqn}/{date}/:getBasket' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', ':getBasket'],
		],
		'/shop/public/{fqn}/{date}/paiement' => [
			'request' => 'shop/public',
			'priority' => 5,
			'route' => ['shop', 'public', '{fqn}', '{date}', 'paiement'],
		],
		'/vat/computeCerfa' => [
			'request' => 'vat/vat',
			'priority' => 5,
			'route' => ['vat', 'computeCerfa'],
		],
		'/vat/doMarkRectified' => [
			'request' => 'vat/vat',
			'priority' => 5,
			'route' => ['vat', 'doMarkRectified'],
		],
		'/vat/doUpdateDeductionChoice' => [
			'request' => 'vat/vat',
			'priority' => 5,
			'route' => ['vat', 'doUpdateDeductionChoice'],
		],
		'/vat/saveCerfa' => [
			'request' => 'vat/vat',
			'priority' => 5,
			'route' => ['vat', 'saveCerfa'],
		],
	],
	'PUT' => [
	],
]);
?>