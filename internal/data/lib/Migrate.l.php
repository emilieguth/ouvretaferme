<?php
namespace data;

/**
 * Pour le lancer à la main : php framework/lime.php -e prod data/migrate
 */
Class MigrateLib {

	const VERSION = 378;



	/**
	 * Le relevé bancaire reçu en justificatif (`proof\Proof`, chantier pieces-justificatives, lot releve-par-email) :
	 * la nature `bank-statement` s'ajoute en fin de liste de l'enum, avec `bankImport`, l'import qu'il fait naître dans
	 * la banque, et `bankImportRefusal`, ce qui l'a retenu. Aucun justificatif ne les porte avant elle. Jouée, elle se
	 * reconnaît à la dernière valeur de `bankImportRefusal`.
	 */
	public static function do378(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'bankImportRefusal'), "'imported'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * L'empreinte du contenu d'un relevé PDF déposé (`bank\Import.fileHash`, chantier import-bank-pdf, lot
	 * empreinte-releve) : `ImportLib::importStatement()` refuse un relevé déjà déposé sur le même compte. La colonne
	 * naît à NULL, les relevés déposés avant elle n'ont pas d'empreinte.
	 */
	public static function do377(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'bankImport') === FALSE
			or SchemaLib::hasColumn($structureBase, 'bankImport', 'fileHash')
		) {
			return;
		}

		new \ModuleAdministration('bank\Import')->rebuild();

	}

	/**
	 * Le rapprochement de plusieurs transactions d'un cahier relié avec un seul règlement de vente de caisse
	 * (`cash\Transaction.reconciliation`, chantier caisse, lot rapprochement-plusieurs-transactions) : `group`
	 * s'ajoute en fin de liste de l'enum. Aucune transaction ne la porte avant elle,
	 * `TransactionLib::reconciliateGroup()` ne l'écrivant qu'à partir de cette version.
	 */
	public static function do376(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'cashTransaction') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'cashTransaction', 'reconciliation'), "'group'")
		) {
			return;
		}

		new \ModuleAdministration('cash\Transaction')->rebuild();

	}

	/**
	 * La TVA autoliquidée d'un achat saisi au cahier de caisse (`cash\Cash`, `vatAutoLiquidation`, chantier caisse,
	 * lot cahier-autoliquidation), à FALSE sur toute ligne déjà saisie : aucune n'a pu la déclarer avant elle.
	 */
	public static function do375(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'cash') === FALSE
			or SchemaLib::hasColumn($structureBase, 'cash', 'vatAutoLiquidation')
		) {
			return;
		}

		new \ModuleAdministration('cash\Cash')->rebuild();

	}

	/**
	 * Le justificatif lu comme un bulletin de paie (`proof\Proof.nature`, chantier pieces-justificatives, lot
	 * bulletin-salaire) : `payslip` s'ajoute en fin de liste de l'enum. Aucun justificatif ne la porte avant elle,
	 * la lecture ne l'écrivant qu'à partir de cette version.
	 */
	public static function do374(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'payslip'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Les saisons où la structure ne reprend aucune série annuelle de la saison précédente (`map\Configuration.seriesImportIgnored`,
	 * chantier maraichage, lot L97-import-saison-precedente), que le bouton Ignorer du plan de culture écrit. La colonne
	 * naît à la liste vide, que la recopie des lignes reçoit en défaut : une colonne json n'en a pas en base, et aucune
	 * structure n'a encore rien ignoré.
	 */
	public static function do373(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'mapConfiguration') === FALSE
			or SchemaLib::hasColumn($structureBase, 'mapConfiguration', 'seriesImportIgnored')
		) {
			return;
		}

		new \ModuleAdministration('map\Configuration')->rebuild(['seriesImportIgnored' => '[]']);

	}

	/**
	 * Le justificatif lu comme le relevé de versements d'une plateforme d'encaissement (`proof\Proof.nature`,
	 * chantier pieces-justificatives, lot releve-plateforme) : `payout-statement` s'ajoute en fin de liste de
	 * l'enum. Aucun justificatif ne la porte avant elle, la lecture ne l'écrivant qu'à partir de cette version.
	 */
	public static function do372(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'payout-statement'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * La facture électronique d'un avoir que la synchronisation a créée seule, son squelette ayant échoué à l'envoi,
	 * porte le net positif de la plateforme au lieu de celui de l'avoir : ses règlements, négatifs, la laissaient payée
	 * en partie. Elle reprend le net de sa facture de vente, comme `SuperpdpBuilderLib::buildInvoice()` le fait
	 * désormais, puis se recalcule sur ses règlements, qui ne bougent pas.
	 *
	 * Les factures électroniques sont lues dans la base de la structure, les avoirs dans la base commune, par des
	 * requêtes distinctes : une requête ne joint jamais les deux bases. Rejouée, elle ne trouve plus rien.
	 */
	public static function do371(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicing') === FALSE
		) {
			return;
		}

		$cInvoicing = \invoicing\Invoicing::model()
			->select('id', 'invoice')
			->whereDirection(\invoicing\Invoicing::OUT)
			->whereInvoice('!=', NULL)
			->whereNetPriceIncludingVat('>', 0)
			->getCollection();

		if($cInvoicing->empty()) {
			return;
		}

		$cInvoice = \selling\Invoice::model()
			->select('id', 'netPriceIncludingVat')
			->whereStructure($eStructure)
			->whereId('IN', $cInvoicing->getColumnCollection('invoice')->getIds())
			->whereNetPriceIncludingVat('<', 0)
			->getCollection(index: 'id');

		foreach($cInvoicing as $eInvoicing) {

			if($cInvoice->offsetExists($eInvoicing['invoice']['id']) === FALSE) {
				continue;
			}

			$eInvoicing['netPriceIncludingVat'] = $cInvoice[$eInvoicing['invoice']['id']]['netPriceIncludingVat'];

			\invoicing\InvoicingLib::update($eInvoicing, ['netPriceIncludingVat']);
			\payment\PaymentTransactionLib::recalculate($eInvoicing);

		}

	}

	/**
	 * Le montant réglé d'une facture électronique (`invoicing\Invoicing.paymentAmount`) perd sa borne basse : il est
	 * négatif sur un avoir, comme celui de la facture de vente. La colonne est déjà signée, la reconstruction ne
	 * change que la borne que le module lit.
	 */
	public static function do370(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicing') === FALSE
		) {
			return;
		}

		new \ModuleAdministration('invoicing\Invoicing')->rebuild();

	}

	/**
	 * Le tiers d'un client particulier, présumé personne physique (C. conso., article liminaire, 1°, LEGIARTI000049464063), en prend la nature,
	 * et le nom et le prénom de la fiche quand il n'en a pas : la reprise de ce que `ThirdPartyLib::fillFromCustomer()`
	 * fait désormais au rattachement. Un tiers dont la nature est posée la garde, un point de vente (destination
	 * collective) et un professionnel ne posent rien, l'entrepreneur individuel étant une personne physique (article L526-22
	 * du code de commerce) que l'annuaire reconnaît à son SIREN.
	 *
	 * Un tiers qui porte un SIREN ou un SIRET, ou qu'un client professionnel désigne aussi, est une entreprise : il
	 * attend l'annuaire, comme au rattachement.
	 *
	 * Rejouée, elle ne change rien : seul un tiers sans nature est écrit.
	 */
	public static function do369(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'thirdParty') === FALSE
			or SchemaLib::hasColumn($structureBase, 'thirdParty', 'type') === FALSE
		) {
			return;
		}

		// Les clients sont lus dans la base commune, les tiers écrits dans la base de la structure, par des requêtes
		// distinctes : une requête ne joint jamais les deux bases
		$cCustomer = \selling\Customer::model()
			->select('thirdParty', 'firstName', 'lastName')
			->whereStructure($eStructure)
			->whereType(\selling\Customer::PRIVATE)
			->whereDestination(\selling\Customer::INDIVIDUAL)
			->whereThirdParty('!=', NULL)
			->getCollection();

		// Un tiers rattaché aussi à un client professionnel est une entreprise, dont l'annuaire donne la nature
		$thirdPartiesPro = \selling\Customer::model()
			->whereStructure($eStructure)
			->whereType(\selling\Customer::PRO)
			->whereThirdParty('!=', NULL)
			->getColumn('thirdParty')
			->getIds();

		$api = \structure\Structure::model()->pdo()->api;

		$quote = fn(?string $value): string => ($value === NULL) ? 'NULL' : $api->quote($value);

		foreach($cCustomer as $eCustomer) {

			if(in_array($eCustomer['thirdParty']['id'], $thirdPartiesPro)) {
				continue;
			}

			SchemaLib::exec(
				'UPDATE '.$api->field($structureBase).'.'.$api->field('thirdParty').
				' SET type = \'natural\', lastName = COALESCE(lastName, '.$quote($eCustomer['lastName']).'), firstNames = COALESCE(firstNames, '.$quote($eCustomer['firstName']).')'.
				' WHERE id = '.(int)$eCustomer['thirdParty']['id'].' AND type IS NULL AND siren IS NULL AND siret IS NULL'
			);

		}

	}

	/**
	 * La date de survenance de chaque écriture (`journal\Operation.occurredAt`, chantier engagement, lot date-survenance,
	 * décidé le 2026-12-10) : le jour de l'opération, que le verrouillage des périodes déclarées à la TVA
	 * gardera quand il redatera une écriture saisie en retard (PCG 1031-4 al. 3). Rien n'est encore redaté : chaque
	 * écriture existante prend sa date d'écriture.
	 *
	 * Pas de `rebuild()`, dont la valeur par défaut ne peut être qu'un littéral et non une autre colonne. Trois étapes,
	 * chacune avec sa garde, pour qu'une migration interrompue entre deux se rejoue : la colonne naît nullable, prend la
	 * date des lignes qui n'en ont pas, puis devient obligatoire.
	 */
	public static function do368(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'journalOperation') === FALSE
		) {
			return;
		}

		if(SchemaLib::hasColumn($structureBase, 'journalOperation', 'occurredAt') === FALSE) {
			SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`journalOperation` ADD COLUMN occurredAt DATE NULL AFTER date');
		}

		if(SchemaLib::isNullable($structureBase, 'journalOperation', 'occurredAt')) {
			SchemaLib::exec('UPDATE `'.$structureBase.'`.`journalOperation` SET occurredAt = date WHERE occurredAt IS NULL');
			SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`journalOperation` MODIFY occurredAt DATE NOT NULL');
		}

	}

	/**
	 * Le compte qu'une ligne reçue tient de l'historique de la structure (`invoicing\Line.accountNumberHistory`,
	 * chantier invoicing, lot compte-historique) : le nombre des autres factures du même fournisseur qui portent ce
	 * compte pour le même article. La colonne naît à NULL : aucun compte posé avant elle ne vient de l'historique.
	 */
	public static function do367(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicingLine') === FALSE
			or SchemaLib::hasColumn($structureBase, 'invoicingLine', 'accountNumberHistory')
		) {
			return;
		}

		new \ModuleAdministration('invoicing\Line')->rebuild();

	}

	/**
	 * Les modes créés par la structure qu'un cahier « Carte bancaire » reçoit en plus du sien (`cash\RegisterMethod`,
	 * chantier caisse, lot cb-multiples, décidé le 2026-12-08). La table naît vide : aucun cahier ne change au
	 * déploiement, chaque structure coche elle-même les modes à recevoir.
	 */
	public static function do366(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'cashRegisterMethod')
		) {
			return;
		}

		new \ModuleAdministration('cash\RegisterMethod')->init();

	}

	/**
	 * La page Contrôle des justificatifs et ses échantillons quittent le produit (décidé le 2026-12-08), avec leurs
	 * quatre tables. Une table qui porte encore des lignes reste en place et se signale au journal des erreurs, pour
	 * qu'aucune donnée ne parte sans qu'on l'ait vue.
	 */
	public static function do365(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		// Les tables qui citent les autres partent avant elles : une écriture tirée cite son échantillon, un
		// échantillon et un compte leur regroupement.
		foreach(['proofSampleOperation', 'proofSample', 'proofAccountGroupAccount', 'proofAccountGroup'] as $table) {

			if(SchemaLib::hasTable($structureBase, $table) === FALSE) {
				continue;
			}

			$rows = SchemaLib::countRows($structureBase, $table);

			if($rows > 0) {
				trigger_error('Structure #'.$eStructure['id'].' : la migration 365 laisse '.$table.', qui porte '.$rows.' ligne(s)', E_USER_WARNING);
				continue;
			}

			SchemaLib::exec('DROP TABLE IF EXISTS `'.$structureBase.'`.`'.$table.'`');

		}

	}

	/**
	 * La période des diagrammes n'est plus un réglage de la structure (décidé le 2026-12-06) : le plan de culture
	 * et l'assolement s'ouvrent sur les douze mois de la saison, ou sur les trente-six mois de l'axe continu, et aucun
	 * écran ne lit plus `map\Configuration.calendarMonthStart` ni `calendarMonthStop`. Les deux colonnes quittent chaque
	 * `mapConfiguration`. Chacune a sa garde : une migration interrompue entre les deux se rejoue sur celle qui reste.
	 */
	public static function do364(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'mapConfiguration') === FALSE
		) {
			return;
		}

		foreach(['calendarMonthStart', 'calendarMonthStop'] as $column) {

			if(SchemaLib::hasColumn($structureBase, 'mapConfiguration', $column)) {
				SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`mapConfiguration` DROP COLUMN '.$column);
			}

		}

	}

	/**
	 * Les deux régimes réels hors bénéfice agricole (`financialYear\FinancialYear.taxSystem` et `help\Year.taxSystem`,
	 * chantier liasse-fiscale, lot non agricole), ajoutés en fin d'enum : une société de services ou une société civile
	 * au réel n'avait que des valeurs BA, qui lui proposaient le régime simplifié agricole de TVA et une 2139 ou une 2143.
	 * Aucun exercice n'est requalifié : la structure corrige elle-même son régime depuis l'exercice.
	 *
	 * Chaque table a sa garde : `helpYear` est posée dans toute base de structure, comptable ou non (do332), quand
	 * `financialYear` n'existe que dans une base comptable. La présence de `reel-normal-general` dans le type rend la
	 * migration rejouable.
	 */
	public static function do363(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		$enum = 'ENUM(\''.implode('\', \'', [
			\financialYear\FinancialYear::MICRO_BA,
			\financialYear\FinancialYear::MICRO_ENTREPRISE,
			\financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			\financialYear\FinancialYear::BA_REEL_NORMAL,
			\financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL,
			\financialYear\FinancialYear::REEL_NORMAL_GENERAL,
		]).'\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL';

		foreach(['financialYear', 'helpYear'] as $table) {

			if(
				SchemaLib::hasTable($structureBase, $table) and
				str_contains(SchemaLib::getColumnType($structureBase, $table, 'taxSystem'), \financialYear\FinancialYear::REEL_NORMAL_GENERAL) === FALSE
			) {
				SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`'.$table.'` MODIFY taxSystem '.$enum);
			}

		}

	}

	/**
	 * La période de chaque ligne d'une facture reçue (`invoicing\Line.periodStartDate` et `periodEndDate`, BG-26,
	 * chantier cloture-gdr, lot periodes-de-ligne), que la clôture reporte au 486 ligne par ligne
	 * (`financialYear\ClosingDeferralLib::getSupplierInvoices()`). Les colonnes naissent vides, puis la réception les
	 * remplit. Une ligne déjà reçue ne se réécrit pas à la synchronisation suivante (`invoicing\LineLib::createIgnore()`) :
	 * sa période se reprend du JSON de la plateforme que la facture garde (`invoicing.raw`), par l'identifiant de la
	 * ligne.
	 *
	 * La reprise suit la règle de la réception (`pdp\SuperpdpBuilderLib::getLinePeriod()`) : deux bornes au format
	 * AAAA-MM-JJ ou aucune, la fin pas avant le début, une date impossible vaut aucune. Seules les factures reçues sont
	 * reprises, la clôture ne lisant pas les lignes d'une facture émise. La condition `periodStartDate IS NULL` rend la
	 * reprise rejouable. Un exercice clos ne change pas : la période ne compte que pour une clôture à venir.
	 */
	public static function do362(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicing') === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicingLine') === FALSE
		) {
			return;
		}

		if(SchemaLib::hasColumn($structureBase, 'invoicingLine', 'periodStartDate') === FALSE) {
			new \ModuleAdministration('invoicing\Line')->rebuild();
		}

		// L'ORM lit la base de la structure, que `StructureLib::connectDatabase()` porte avant de migrer. Seules les
		// factures dont une ligne porte une période se lisent avec leur JSON.
		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'raw'])
			->where(\invoicing\InvoicingLib::getDirectionCondition(\invoicing\Invoicing::IN, 'm1'))
			->where('JSON_CONTAINS_PATH(m1.raw, \'one\', \'$.lines[*].period\')')
			->getCollection();

		foreach($cInvoicing as $eInvoicing) {

			$periods = [];

			// Le JSON vient de la plateforme : une clé peut manquer
			foreach($eInvoicing['raw']['lines'] ?? [] as $line) {

				$identifier = (string)($line['identifier'] ?? '');

				// Un identifiant en double garde sa première ligne, comme la réception, qui ignore la suivante
				// (`invoicing\LineLib::createIgnore()`)
				if(array_key_exists($identifier, $periods)) {
					continue;
				}

				$start = $line['period']['start_date'] ?? NULL;
				$end = $line['period']['end_date'] ?? NULL;

				$isValid = (
					\Filter::check('date', $start)
					and \Filter::check('date', $end)
					and $end >= $start
				);

				$periods[$identifier] = $isValid ? [$start, $end] : NULL;

			}

			$periods = array_filter($periods);

			if($periods === []) {
				continue;
			}

			// Une clé de tableau faite de chiffres devient un entier, que MySQL comparerait en nombre (« 03 » = 3)
			$cLine = \invoicing\Line::model()
				->select(['id', 'identifier'])
				->whereInvoicing($eInvoicing)
				->whereIdentifier('IN', array_map(strval(...), array_keys($periods)))
				->wherePeriodStartDate(NULL)
				->getCollection();

			foreach($cLine as $eLine) {

				[$eLine['periodStartDate'], $eLine['periodEndDate']] = $periods[$eLine['identifier']];

				// Sans build() : la période suit la règle de la réception, éprouvée plus haut sur le JSON
				\invoicing\LineLib::update($eLine, ['periodStartDate', 'periodEndDate']);

			}

		}

	}

	/**
	 * La part non déductible d'une dépréciation (`asset\Depreciation.nonDeductible`, chantier cloture-gdr, lot
	 * depreciation-deductibilite-plafond), à 0 : toute dépréciation déjà saisie reste déductible, comme le produit
	 * l'a toujours traitée. Les lignes de dotation d'une fiche reçoivent deux types neufs, le transfert annuel du 29 au
	 * 28 (avis CNC 2006-12) et la reprise annuelle de la part non déductible, ajoutés en fin d'enum.
	 *
	 * Le transfert remplace le dérogatoire qu'une dépréciation ouvrait seule (`AssetLib::hasFiscalDivergence()`) : une
	 * fiche dépréciée sans autre écart entre ses deux plans sort de `isExcess`, en valeur cible. Une fiche dont le 145 a
	 * déjà reçu une dotation garde son drapeau, comme `AssetLib::hasFiscalDivergence()` le lui garde : c'est lui qui
	 * reprend ce solde à la clôture ou à la sortie. La règle se lit dans `AssetLib::hasFiscalDivergence()`, seule
	 * à la dire : la migration l'applique à chaque fiche dérogatoire qui porte une dépréciation.
	 */
	public static function do361(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'asset') === FALSE
			or SchemaLib::hasTable($structureBase, 'assetDepreciation') === FALSE
			or SchemaLib::hasTable($structureBase, 'assetAmortization') === FALSE
		) {
			return;
		}

		if(SchemaLib::hasColumn($structureBase, 'assetDepreciation', 'nonDeductible') === FALSE) {
			SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`assetDepreciation` ADD COLUMN nonDeductible DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER reason, ALGORITHM=INSTANT');
		}

		if(str_contains(SchemaLib::getColumnType($structureBase, 'assetAmortization', 'type'), \asset\Amortization::TRANSFER) === FALSE) {
			SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`assetAmortization` MODIFY type ENUM(\''.\asset\Amortization::ECONOMIC.'\', \''.\asset\Amortization::EXCESS.'\', \''.\asset\Amortization::TRANSFER.'\', \''.\asset\Amortization::RELEASE.'\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
		}

		$assets = \asset\Depreciation::model()
			->select('asset')
			->getColumn('asset')
			->getIds();

		if($assets === []) {
			return;
		}

		// Les seules colonnes que hasFiscalDivergence() lit : une base migrée plus tard n'a pas encore celles que les
		// migrations suivantes ajoutent au module
		$cAsset = \asset\Asset::model()
			->select(['id', 'isExcess', 'isGrant', 'economicMode', 'economicDuration', 'fiscalMode', 'fiscalDuration', 'residualValue', 'reintegratedAmortization'])
			->whereId('IN', $assets)
			->whereIsExcess(TRUE)
			->getCollection();

		$cAssetAligned = $cAsset->find(fn($eAsset) => \asset\AssetLib::hasFiscalDivergence($eAsset) === FALSE);

		if($cAssetAligned->empty()) {
			return;
		}

		// updateCollection() et non update() : le drapeau est le seul changement, et update() recalculerait la fin du
		// plan et le libellé de compte de fiches que la migration ne touche pas
		\asset\AssetLib::updateCollection($cAssetAligned, new \asset\Asset(['isExcess' => FALSE]), ['isExcess']);

	}

	/**
	 * Le réglage « Quinconce » d'une culture (`series\Cultivation.stagger`, chantier maraichage, lot
	 * L56-quinconce-retabli), retiré le 2026-10-31 avec ses valeurs et rétabli le 2026-12-06 : chaque culture repart
	 * en rangs droits.
	 */
	public static function do360(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'seriesCultivation') === FALSE
			or SchemaLib::hasColumn($structureBase, 'seriesCultivation', 'stagger')
		) {
			return;
		}

		SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`seriesCultivation` ADD COLUMN stagger TINYINT(1) NOT NULL DEFAULT 0 AFTER plantSpacing, ALGORITHM=INSTANT');

	}

	/**
	 * Le jour de la dernière note d'une variété (`plant\Variety.ratedAt`, chantier bibliotheque, lot
	 * L2-noter-apres-cloture) : deux ans après, la clôture d'une série propose d'actualiser la note. La colonne naît
	 * vide, puis chaque note déjà donnée reçoit sa date, sous la condition `ratedAt IS NULL` qui rend la reprise rejouable.
	 */
	public static function do359(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'plantVariety') === FALSE
		) {
			return;
		}

		if(SchemaLib::hasColumn($structureBase, 'plantVariety', 'ratedAt') === FALSE) {
			new \ModuleAdministration('plant\Variety')->rebuild();
		}

		// Une note déjà donnée prend le jour de sa ligne dans la table commune des votes, que chaque enregistrement
		// réécrit (décidé le 2026-12-06). Une note sans ligne prend le 2026-11-08, jour où la table est née
		// et le plus ancien qu'elle puisse porter.
		SchemaLib::exec('
			UPDATE `'.$structureBase.'`.`plantVariety` v
			LEFT JOIN `'.$base.'`.`aggregateVarietyRating` a ON a.structure = '.(int)$eStructure['id'].' AND a.variety = v.id
			SET v.ratedAt = COALESCE(DATE(a.updatedAt), \'2026-11-08\')
			WHERE v.ratingStatus = \''.\plant\Variety::RATED.'\' AND v.ratedAt IS NULL
		');

	}

	/**
	 * L'identité de la personne qui tient l'exercice (`financialYear\FinancialYear`, de `legalName` à `legalEmail`,
	 * chantier changement-siret, lot L1), que la clôture fige désormais. Un exercice clos avant elle lisait la
	 * structure du jour : il en reçoit une copie, en valeurs brutes, qui est ce qu'il imprime déjà, donc aucun document
	 * ne change. Une structure sans SIRET ne fige rien et ses exercices continuent de lire la structure, comme
	 * `FinancialYearLib::getIdentity()` le veut pour un exercice dont le SIRET est vide. Un exercice ouvert ne reçoit
	 * rien : il se fige à sa clôture.
	 *
	 * La structure se relit dans la base commune, par son identifiant : la migration reçoit celle de l'appelant de
	 * `connectDatabase()`, sous une sélection qu'aucun appelant ne garantit. Le numéro de TVA vit dans les réglages
	 * (`structureConfiguration`). La reprise ne touche qu'un exercice clos dont le SIRET est vide : rejouée, elle ne
	 * trouve plus rien, et une reprise interrompue reprend où elle s'est arrêtée.
	 */
	public static function do358(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYear') === FALSE
		) {
			return;
		}

		if(SchemaLib::hasColumn($structureBase, 'financialYear', 'legalName') === FALSE) {
			new \ModuleAdministration('financialYear\FinancialYear')->rebuild();
		}

		// La structure et sa configuration sont lues dans la base commune, l'exercice est écrit dans la base de la
		// structure, par trois requêtes : une requête ne joint jamais les deux bases
		$eStructureSaved = \structure\Structure::model()
			->select('legalName', 'siret', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCountry', 'legalEmail')
			->whereId($eStructure)
			->get();

		if($eStructureSaved['siret'] === NULL) {
			return;
		}

		$eConfiguration = \structure\Configuration::model()
			->select('vatNumber')
			->whereStructure($eStructure)
			->get();

		$identity = $eStructureSaved->extracts(['legalName', 'siret', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalEmail']) + [
			'legalCountry' => $eStructureSaved['legalCountry']->empty() ? NULL : $eStructureSaved['legalCountry']['id'],
			'vatNumber' => $eConfiguration['vatNumber'],
		];

		$api = \structure\Structure::model()->pdo()->api;

		$values = [];

		foreach($identity as $column => $value) {
			$values[] = $api->field($column).' = '.($value === NULL ? 'NULL' : $api->quote((string)$value));
		}

		SchemaLib::exec('UPDATE '.$api->field($structureBase).'.'.$api->field('financialYear').' SET '.implode(', ', $values).' WHERE status = \'close\' AND siret IS NULL');

	}

	/**
	 * La période des diagrammes (`map\Configuration.calendarMonthStart` et `calendarMonthStop`) prend pour défaut la
	 * saison seule, de janvier à décembre (décidé le 2026-12-04) : les deux colonnes perdent leur défaut, et les
	 * configurations restées à l'ancien, d'octobre n - 1 à mars n + 1, passent à la saison. Celles qu'une structure a
	 * réglées autrement restent.
	 *
	 * Le défaut seul dit si la migration est jouée : la période se règle dans les paramètres, et une structure qui y
	 * choisirait octobre et mars après la migration serait reprise par un rejeu qui compterait les lignes.
	 */
	public static function do357(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'mapConfiguration') === FALSE
			or SchemaLib::getColumnDefault($structureBase, 'mapConfiguration', 'calendarMonthStart') !== '10'
		) {
			return;
		}

		// Le défaut change après la reprise : une migration interrompue entre les deux garde l'ancien défaut et se rejoue
		SchemaLib::exec('UPDATE `'.$structureBase.'`.`mapConfiguration` SET calendarMonthStart = NULL, calendarMonthStop = NULL WHERE calendarMonthStart = 10 AND calendarMonthStop = 3');

		SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`mapConfiguration` ALTER COLUMN calendarMonthStart SET DEFAULT NULL, ALTER COLUMN calendarMonthStop SET DEFAULT NULL, ALGORITHM=INSTANT');

	}

	/**
	 * Une semaine 53 posée dans une année ISO qui n'en a pas (`2025-W53`) passe à la semaine 1 de l'année suivante,
	 * qui commence le même lundi : `\Filter::check('week')` la refuse désormais (lot semaine-53-serveur), et sa ligne ne
	 * pourrait plus être enregistrée telle quelle. L'année ISO a 53 semaines quand son 28 décembre tombe en semaine 53.
	 * La migration réécrit les colonnes de type semaine des bases de structure. Une semaine réécrite ne remplit plus la
	 * condition, le rejeu ne change rien. Les listes `series\Cultivation.harvestWeeksExpected`, que `build()` relit
	 * semaine par semaine, ne sont pas reprises : la production n'en porte aucune à corriger (comptées le 2026-12-05).
	 * L'année 9999 reste telle quelle : sa semaine 1 suivante, `10000-W01`, n'entre pas dans un `char(8)`, et le mode
	 * strict refuserait l'UPDATE entier.
	 */
	public static function do355(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		$columns = [
			'seriesRepeat' => ['stop'],
			'seriesTask' => ['plannedWeek', 'doneWeek'],
			'seriesHarvest' => ['week'],
			'seriesTimesheet' => ['week'],
			'planningReminder' => ['week'],
		];

		foreach($columns as $table => $list) {

			if(SchemaLib::hasTable($structureBase, $table) === FALSE) {
				continue;
			}

			foreach($list as $column) {
				SchemaLib::exec('UPDATE `'.$structureBase.'`.`'.$table.'` SET '.$column.' = CONCAT(CAST(LEFT('.$column.', 4) AS UNSIGNED) + 1, \'-W01\') WHERE RIGHT('.$column.', 3) = \'W53\' AND LEFT('.$column.', 4) < \'9999\' AND WEEK(CONCAT(LEFT('.$column.', 4), \'-12-28\'), 3) <> 53');
			}

		}

	}

	/**
	 * La place de chaque carte de jardin sur la toile du Plan de l'assolement (`map\Plot.gardenLargeX` et suivantes,
	 * chantier assolement-rotations, lot R4), une paire par mode. Les colonnes naissent à NULL : aucun jardin n'a de
	 * place tant qu'un membre ne l'a pas disposé, et la toile les range à la suite dans l'ordre de la liste.
	 */
	public static function do356(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'mapPlot') === FALSE
			or SchemaLib::hasColumn($structureBase, 'mapPlot', 'gardenLargeX')
		) {
			return;
		}

		SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`mapPlot` ADD COLUMN gardenLargeX INT UNSIGNED DEFAULT NULL AFTER position, ADD COLUMN gardenLargeY INT UNSIGNED DEFAULT NULL AFTER gardenLargeX, ADD COLUMN gardenDenseX INT UNSIGNED DEFAULT NULL AFTER gardenLargeY, ADD COLUMN gardenDenseY INT UNSIGNED DEFAULT NULL AFTER gardenDenseX, ALGORITHM=INSTANT');

	}

	/**
	 * Une fiche dont la durée fiscale est plus longue que la durée comptable réintègre l'excédent de la dotation
	 * comptable sur l'annuité fiscale, puis le déduit (`asset\Asset::hasSlowerFiscalDivergence()`), et son plan ne le
	 * calcule que sous `isExcess`. `AssetLib::update()` le pose à l'enregistrement, donc une fiche enregistrée avant
	 * que le profil y entre le porte encore à faux.
	 * Valeur cible, sur toutes les fiches du profil, sorties comprises, dont la liasse de l'exercice de sortie lit
	 * le stock. Aucune écriture au journal : ce profil ne dote le 145 qu'avec deux plans dégressifs, et la reprise d'un exercice
	 * déjà doté reste celle que le journal porte.
	 */
	public static function do354(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'asset') === FALSE
			or SchemaLib::hasColumn($structureBase, 'asset', 'isExcess') === FALSE
		) {
			return;
		}

		SchemaLib::exec('UPDATE `'.$structureBase.'`.`asset` SET isExcess = 1 WHERE isExcess = 0 AND isGrant = 0 AND economicMode IN (\''.\asset\Asset::LINEAR.'\', \''.\asset\Asset::DEGRESSIVE.'\') AND fiscalMode IN (\''.\asset\Asset::LINEAR.'\', \''.\asset\Asset::DEGRESSIVE.'\') AND economicDuration IS NOT NULL AND fiscalDuration > economicDuration');

	}

	/**
	 * Le justificatif d'où une vente importée a été créée (`external\Document.proof`, chantier ticket-balance, lot
	 * justificatif-vente), avec son index. Les documents existants restent à NULL : ils viennent tous d'un dépôt.
	 */
	public static function do353(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'externalDocument') === FALSE
			or SchemaLib::hasColumn($structureBase, 'externalDocument', 'proof')
		) {
			return;
		}

		new \ModuleAdministration('external\Document')->rebuild();

	}

	/**
	 * Les index des lignes de caisse par transaction et par mouvement bancaire (`cash\Cash`, `["transaction"]` et
	 * `["cashflow"]`, relevé de performance du lot cahier-bureau) : la page d'une opération lit les lignes de sa
	 * transaction (`CashLib::fillOperation()`), et la commission d'une suggestion bancaire cherche si le mouvement est
	 * déjà au cahier (`SuggestionLib::fillCardFee()`). L'index `["register", "transaction"]` ne sert pas une requête qui
	 * ne filtre pas sur le cahier : les deux parcouraient la table entière.
	 */
	public static function do352(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'cash') === FALSE
			or SchemaLib::hasIndex($structureBase, 'cash', 'cash_index_7')
		) {
			return;
		}

		new \ModuleAdministration('cash\Cash')->rebuild();

	}

	/**
	 * L'affectation d'une écriture sans tiers, qui ne se modifie plus, au bénéficiaire pour qui la structure la compte
	 * dans la déclaration des honoraires (lot DAS-2 affectation).
	 */
	public static function do351(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'feesAssignment')
		) {
			return;
		}

		new \ModuleAdministration('fees\Assignment')->init();

	}

	/**
	 * L'excédent comptable réintégré et pas encore déduit à la reprise d'une immobilisation
	 * (`asset\Asset.reintegratedAmortization`), que la cession partielle reporte sur la part conservée. La colonne naît
	 * à 0 : le plan d'une fiche existante reste celui d'avant.
	 */
	public static function do350(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'asset') === FALSE
			or SchemaLib::hasColumn($structureBase, 'asset', 'reintegratedAmortization')
		) {
			return;
		}

		new \ModuleAdministration('asset\Asset')->rebuild();

	}

	/**
	 * Un import FEC retiré après sa fin (`financialYear\Import.status`, valeur `withdrawn`, chantier
	 * import-fec-libre-service, lot L4-3) se distingue d'un import abandonné avant sa fin, qui reste `cancelled`.
	 * La valeur s'ajoute en fin d'enum : aucune ligne existante ne change.
	 */
	public static function do349(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYearImport') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'financialYearImport', 'status'), "'withdrawn'")
		) {
			return;
		}

		new \ModuleAdministration('financialYear\Import')->rebuild();

	}

	/**
	 * La trace des dépôts et des réouvertures d'une déclaration des honoraires, qui garde la photo de ce qui a été déposé.
	 */
	public static function do348(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'feesHistory')
		) {
			return;
		}

		new \ModuleAdministration('fees\History')->init();

	}

	/**
	 * La nature et le montant qu'une structure choisit pour un groupe de sommes d'un bénéficiaire de la déclaration des honoraires.
	 */
	public static function do347(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'feesAmount')
		) {
			return;
		}

		new \ModuleAdministration('fees\Amount')->init();

	}

	/**
	 * Les choix d'une structure sur un bénéficiaire de la déclaration des honoraires (sommes déjà déclarées en DSN).
	 */
	public static function do346(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'feesBeneficiary')
		) {
			return;
		}

		new \ModuleAdministration('fees\Beneficiary')->init();

	}

	/**
	 * La déclaration des honoraires (DAS-2) d'une année civile, lot DAS-2 bout 2. Le relevé se calcule à la lecture : la
	 * table naît vide, et une ligne n'y entre qu'au premier choix de la structure.
	 */
	public static function do345(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'feesDeclaration')
		) {
			return;
		}

		new \ModuleAdministration('fees\Declaration')->init();

	}

	/**
	 * La profession et le code INSEE de la commune d'un tiers (`thirdParty\ThirdParty.profession`, `legalCityCode`, lot
	 * DAS-2, bout 2), que la déclaration des honoraires porte en zones AH et AG. Les colonnes naissent vides ; le code
	 * INSEE se remplit par l'outil `thirdParty/configure/fillCityCode`, rejoué à la main, jamais ici, une migration se
	 * jouant à la connexion d'un utilisateur.
	 */
	public static function do344(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'thirdParty') === FALSE
			or SchemaLib::hasColumn($structureBase, 'thirdParty', 'legalCityCode')
		) {
			return;
		}

		new \ModuleAdministration('thirdParty\ThirdParty')->rebuild();

	}

	/**
	 * Une espèce masquée du prévisionnel d'une saison (`plant\Forecast.hidden`, chantier previsionnel, lot
	 * L7-masquer) : la colonne naît à FALSE, aucune espèce n'est masquée avant que la structure le demande.
	 */
	public static function do343(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'plantForecast') === FALSE
			or SchemaLib::hasColumn($structureBase, 'plantForecast', 'hidden')
		) {
			return;
		}

		new \ModuleAdministration('plant\Forecast')->rebuild();

	}

	/**
	 * La nature d'un tiers, personne physique ou morale, et le nom et les prénoms d'une personne physique
	 * (`thirdParty\ThirdParty.type`, `lastName`, `firstNames`, lot DAS-2, bout 1), que la déclaration des honoraires
	 * sépare. Les colonnes naissent vides ; l'annuaire les remplit pour les tiers déjà connus par un script joué une
	 * fois au déploiement (`thirdParty/configure/fillTypeFromDirectory`), jamais ici, une migration se jouant à la
	 * connexion d'un utilisateur.
	 */
	public static function do342(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'thirdParty') === FALSE
			or SchemaLib::hasColumn($structureBase, 'thirdParty', 'firstNames')
		) {
			return;
		}

		new \ModuleAdministration('thirdParty\ThirdParty')->rebuild();

	}

	/**
	 * Une trace du journal désigne le justificatif qu'elle raconte (`securing\Log.proof`, chantier
	 * pieces-justificatives, lot fiche-agencement), que lisent l'historique de sa fiche et la purge
	 * (`LogLib::clean()`). La colonne naît à NULL, puis les traces d'un justificatif déjà écrites la reçoivent depuis
	 * leur `data`, où elles le citent toutes par son identifiant (`LogLib::refProof()`). Une trace dont l'identifiant
	 * n'est pas un entier reste à NULL, et seule une trace encore à NULL est reprise : la passe suivante ne change rien.
	 */
	public static function do341(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'securingLog') === FALSE
		) {
			return;
		}

		if(SchemaLib::hasColumn($structureBase, 'securingLog', 'proof') === FALSE) {
			new \ModuleAdministration('securing\Log')->rebuild();
		}

		SchemaLib::exec('UPDATE `'.$structureBase.'`.`securingLog` SET proof = CAST(JSON_EXTRACT(data, \'$.proof.id\') AS UNSIGNED) WHERE proof IS NULL AND event LIKE \'proof-%\' AND JSON_TYPE(JSON_EXTRACT(data, \'$.proof.id\')) = \'INTEGER\'');

	}

	/**
	 * Un plateau de semis a toujours sa taille (chantier pepiniere, lot L2-surface) : celui qui n'en a pas reçoit
	 * 60 × 40 cm (`work\Tool::TRAY_LENGTH_DEFAULT`, `TRAY_WIDTH_DEFAULT`), que `RoutineLib::checkTray()` pose depuis sur
	 * toute écriture sans taille. Seul un objet sans longueur ni largeur est repris : une taille saisie reste, et une
	 * valeur qui n'est pas un objet ne recevrait rien de `JSON_SET`, donc serait reprise à chaque passe sans changer.
	 */
	public static function do340(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'workTool') === FALSE
		) {
			return;
		}

		SchemaLib::exec('UPDATE `'.$structureBase.'`.`workTool` SET routineValue = JSON_SET(routineValue, \'$.length\', '.\work\Tool::TRAY_LENGTH_DEFAULT.', \'$.width\', '.\work\Tool::TRAY_WIDTH_DEFAULT.') WHERE routineName = \'tray\' AND JSON_TYPE(routineValue) = \'OBJECT\' AND JSON_CONTAINS_PATH(routineValue, \'one\', \'$.length\', \'$.width\') = 0');

	}

	/**
	 * La surface de la pépinière (`map\Configuration.nurseryArea`, chantier pepiniere, lot L2-surface), contre laquelle
	 * la Pépinière compte la place des plateaux chaque semaine. La colonne naît à NULL : aucune structure ne l'a
	 * renseignée.
	 */
	public static function do339(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'mapConfiguration') === FALSE
			or SchemaLib::hasColumn($structureBase, 'mapConfiguration', 'nurseryArea')
		) {
			return;
		}

		new \ModuleAdministration('map\Configuration')->rebuild();

	}

	/**
	 * `stripe` et `sumup` de `cash\Register` deviennent l'identifiant du compte Stripe ou SumUp, un `?int32(1, null)`, et
	 * non plus l'élément `payment\Stripe` ou `sumup\Sumup` (chantier open-source, lots po-6-stripe et po-7-sumup) : le
	 * schéma ouvert de cash ne nomme plus le connecteur. Les deux types s'écrivent `int unsigned` en base
	 * (`ModuleAdministration::createTable()`) : la table n'est reconstruite que si l'une des colonnes s'en écarte.
	 */
	public static function do338(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'cashRegister') === FALSE
		) {
			return;
		}

		if(
			SchemaLib::getColumnType($structureBase, 'cashRegister', 'stripe') !== 'int unsigned'
			or SchemaLib::getColumnType($structureBase, 'cashRegister', 'sumup') !== 'int unsigned'
		) {
			new \ModuleAdministration('cash\Register')->rebuild();
		}

	}

	/**
	 * Les séries, les interventions, les photos et les échéances du planning de la structure (packages `series`,
	 * `gallery` et `planning`) quittent la base commune pour la sienne (chantier open-source, lot 8-6c2), avec leurs
	 * identifiants, que les rapports d'analyse, les agrégats de cultures et les événements de webhook citent depuis la
	 * base commune. Les treize tables portent toutes la colonne `structure`.
	 */
	public static function do337(\structure\Structure $eStructure, string $base, string $structureBase) {

		self::copyFromCommon($eStructure, $base, $structureBase, [
			'series\Comment' => 'seriesComment',
			'series\Cultivation' => 'seriesCultivation',
			'series\Harvest' => 'seriesHarvest',
			'series\History' => 'seriesHistory',
			'series\Place' => 'seriesPlace',
			'series\Repeat' => 'seriesRepeat',
			'series\Series' => 'series',
			'series\Slice' => 'seriesSlice',
			'series\Task' => 'seriesTask',
			'series\Timesheet' => 'seriesTimesheet',
			'gallery\Photo' => 'galleryPhoto',
			'planning\Due' => 'planningDue',
			'planning\Reminder' => 'planningReminder',
		]);

	}

	/**
	 * La part de la taxe d'une facture reçue que la constatation de la déduction crédite au 44586
	 * (`vat\DeclarationPurchase.vatAccrued`, chantier tva-case-0033, lot tva-biens-periode-droit), pour solder le débit
	 * que la clôture y a posé. La colonne naît à 0 : aucune trace écrite avant elle n'a crédité le 44586.
	 */
	public static function do336(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'vatDeclarationPurchase') === FALSE
			or SchemaLib::hasColumn($structureBase, 'vatDeclarationPurchase', 'vatAccrued')
		) {
			return;
		}

		new \ModuleAdministration('vat\DeclarationPurchase')->rebuild();

	}

	/**
	 * La correction du solde initial d'un cahier de caisse (`cash\Cash.source`, valeur `initial-correction` ajoutée en
	 * fin de liste de l'enum, chantier caisse, lot correction-solde-initial). Aucune ligne ne la porte avant elle,
	 * `CashLib::create()` ne l'écrivant qu'à partir de cette version.
	 */
	public static function do335(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'cash') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'cash', 'source'), "'initial-correction'")
		) {
			return;
		}

		new \ModuleAdministration('cash\Cash')->rebuild();

	}

	/**
	 * `partner` de `invoicing\Invoicing`, `invoicing\Event` et `invoicing\OutgoingEvent` devient l'identifiant du
	 * partenaire de la plateforme agréée, un `int32(1, null)`, et non plus l'élément `pdp\Partner` (chantier
	 * open-source, lot po-4-superpdp) : le code ouvert de invoicing ne nomme plus le connecteur. Les deux types
	 * s'écrivent `int unsigned NOT NULL` en base (`ModuleAdministration::createTable()`), mesuré sur toutes les
	 * bases de structure de dev : chaque table n'est reconstruite que si sa colonne s'en écarte.
	 */
	public static function do334(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicing') === FALSE
		) {
			return;
		}

		if(SchemaLib::getColumnType($structureBase, 'invoicing', 'partner') !== 'int unsigned') {
			new \ModuleAdministration('invoicing\Invoicing')->rebuild();
		}

		if(SchemaLib::hasTable($structureBase, 'invoicingEvent') and SchemaLib::getColumnType($structureBase, 'invoicingEvent', 'partner') !== 'int unsigned') {
			new \ModuleAdministration('invoicing\Event')->rebuild();
		}

		if(SchemaLib::hasTable($structureBase, 'invoicingOutgoingEvent') and SchemaLib::getColumnType($structureBase, 'invoicingOutgoingEvent', 'partner') !== 'int unsigned') {
			new \ModuleAdministration('invoicing\OutgoingEvent')->rebuild();
		}

	}

	/**
	 * Le 601 du plan agricole désigne le 44566 dans le plan des exercices ouverts (`account\Account.vatClass`), comme ses
	 * voisins 6011 et 602 : sans lui, la TVA d'un achat passé sur un sous-compte nu du 601 ne trouve pas sa contrepartie
	 * à l'import FEC, et la déclaration ne la compte pas. Le plan générique le reçoit à part, en base commune
	 * (migration/2026-11-24-compte-601-tva-deductible.md).
	 *
	 * Seul un 601 du plan livré qui n'a encore aucun compte de TVA est touché : un compte de TVA que la structure a choisi
	 * reste. Un exercice clos garde le plan avec lequel il a été clos et exporté, sauf le dernier de la base : le
	 * prochain exercice recopie son plan (`AccountLib::duplicateForFinancialYear()`), et une structure sans exercice
	 * ouvert ouvrirait sinon le suivant sans compte de TVA au 601. Le compte de TVA ne porte aucune écriture, il ne
	 * sert qu'à rattacher les suivantes. La valeur est écrite en clair : une migration garde celles de son époque.
	 */
	public static function do333(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'account') === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYear') === FALSE
		) {
			return;
		}

		SchemaLib::exec('
			UPDATE `'.$structureBase.'`.`account` a
			JOIN `'.$structureBase.'`.`financialYear` f ON f.id = a.financialYear
			SET a.vatClass = \'44566\'
			WHERE
				(
					f.status = \'open\' OR
					f.id = (SELECT last.id FROM (SELECT id FROM `'.$structureBase.'`.`financialYear` ORDER BY startDate DESC LIMIT 1) last)
				) AND
				f.plan = \'agricultural\' AND
				a.custom = 0 AND
				a.class = \'601\' AND
				a.vatClass IS NULL
		');

	}

	/**
	 * Le type de comptabilité de chaque exercice déclaré dans une demande d'aide (`help\Year.accountingType`,
	 * chantier aide-comptable-type). La colonne naît vide : aucune demande ne le portait avant elle. La table
	 * est posée à la création de toute base de structure, comptable ou non (`StructureSetting::getStartPackages()`).
	 */
	public static function do332(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'helpYear') === FALSE
			or SchemaLib::hasColumn($structureBase, 'helpYear', 'accountingType')
		) {
			return;
		}

		new \ModuleAdministration('help\Year')->rebuild();

	}

	/**
	 * Le fournisseur à la TVA sur les encaissements (`thirdParty\ThirdParty.hasSupplierVatOnPayment`, chantier
	 * tva-case-0033, lot tva-biens-periode-droit). La colonne naît à FALSE, ce qui laisse chaque facture à sa règle
	 * d'avant : aucun tiers ne portait la marque avant elle.
	 */
	public static function do331(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'thirdParty') === FALSE
			or SchemaLib::hasColumn($structureBase, 'thirdParty', 'hasSupplierVatOnPayment')
		) {
			return;
		}

		new \ModuleAdministration('thirdParty\ThirdParty')->rebuild();

	}

	/**
	 * Le choix de l'utilisateur entre la déduction sur la période du droit et la déduction au paiement d'une facture
	 * reçue (`invoicing\Invoicing.vatDeductionChoice`, chantier tva-case-0033, lot tva-biens-periode-droit). La colonne
	 * naît vide, ce qui laisse la règle décider : aucune facture n'en portait avant elle.
	 */
	public static function do330(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicing') === FALSE
			or SchemaLib::hasColumn($structureBase, 'invoicing', 'vatDeductionChoice')
		) {
			return;
		}

		new \ModuleAdministration('invoicing\Invoicing')->rebuild();

	}

	/**
	 * Les factures reçues dont une déclaration de TVA a déduit la taxe sur la période du droit, avant leur règlement
	 * (`vat\DeclarationPurchase`, chantier tva-case-0033, lot tva-biens-periode-droit), créée vide : aucune
	 * déclaration ne les prenait avant elle.
	 */
	public static function do329(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'vatDeclarationPurchase')
		) {
			return;
		}

		new \ModuleAdministration('vat\DeclarationPurchase')->init();

	}

	/**
	 * Les libellés des plans association et agricole qui disaient autre chose que le règlement dont le compte vient
	 * suivent son texte dans le plan des exercices ouverts (`account\Account.description`) : 461 et 466 de l'association
	 * étaient inversés. Le plan générique les reçoit à part, en base commune
	 * (migration/2026-11-24-libelles-de-sens-plans-comptables.md).
	 *
	 * Mêmes bornes que `do327` : le type de plan, un compte du plan livré, un libellé encore celui qui a été livré.
	 */
	public static function do328(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'account') === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYear') === FALSE
		) {
			return;
		}

		$labels = [
			'agricultural' => [
				['131', 'Subventions d’investissement', 'Subventions d\'investissement octroyées'],
				['139', 'Amortissement des subventions d\'investissement inscrites au résultat', 'Subventions d\'investissement inscrites au compte de résultat'],
				['231', 'Constructions en cours', 'Immobilisations corporelles en cours'],
				['606', 'Fournitures non stockables - eau, énergie', 'Achats non stockés de fournitures'],
			],
			'association' => [
				['10', 'Capital et réserves', 'Fonds propres et réserves'],
				['131', 'Subventions d’équipement', 'Subventions d\'investissement octroyées'],
				['139', 'Subventions inscrites au compte de résultat', 'Subventions d\'investissement inscrites au compte de résultat'],
				['15', 'Provisions pour risques et charges', 'Provisions'],
				['41', 'Clients et comptes rattachés', 'Clients, adhérents, usagers et comptes rattachés'],
				['45', 'Groupe, communautés d\'exploitation et associés', 'Confédération, fédération, union, entités affiliées'],
				['461', 'Dettes des legs ou donations', 'Créances reçues par legs ou donations'],
				['466', 'Créances reçues par legs ou donations', 'Dettes des legs ou donations'],
				['468', 'Divers comptes créditeurs et charges à payer', 'Divers charges à payer et produits à recevoir'],
				['7542', 'Mécénat', 'Mécénats'],
				['7891', 'Utilisations des fonds reportés', 'Utilisations de fonds reportés'],
				['7894', 'Utilisations des fonds dédiés sur subventions', 'Utilisations des fonds dédiés sur subventions d\'exploitation'],
			],
		];

		$api = \structure\Structure::model()->pdo()->api;

		foreach($labels as $plan => $corrections) {

			foreach($corrections as [$class, $descriptionDelivered, $description]) {

				SchemaLib::exec('
					UPDATE `'.$structureBase.'`.`account` a
					JOIN `'.$structureBase.'`.`financialYear` f ON f.id = a.financialYear
					SET a.description = '.$api->quote($description).'
					WHERE
						f.status = \'open\' AND
						f.plan = \''.$plan.'\' AND
						a.custom = 0 AND
						a.class = \''.$class.'\' AND
						CAST(a.description AS BINARY) = CAST('.$api->quote($descriptionDelivered).' AS BINARY)
				');

			}

		}

	}

	/**
	 * Les libellés abîmés des plans livrés (mot coupé ou tronqué, retour à la ligne, libellé d'un compte voisin, faute
	 * d'orthographe) sont corrigés dans le plan des exercices ouverts (`account\Account.description`). Le plan générique
	 * les reçoit à part, en base commune (migration/2026-11-23-libelles-plans-comptables.md).
	 *
	 * Un même numéro porte un autre libellé d'un plan à l'autre : la correction est donc prise par type de plan, et ne
	 * s'applique qu'à un compte du plan livré dont le libellé est encore celui qui a été livré. La comparaison est faite
	 * octet par octet, la collation de la colonne ne distinguant ni la casse ni les accents. Un exercice clos garde le
	 * plan avec lequel il a été clos et exporté.
	 *
	 * Les valeurs sont écrites en clair : une migration garde celles de son époque.
	 */
	public static function do327(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'account') === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYear') === FALSE
		) {
			return;
		}

		$labels = [
			'agricultural' => [
				['139', 'Amortissement des subventions d\'investissements inscrites au résultat', 'Amortissement des subventions d\'investissement inscrites au résultat'],
				['2157', 'Agencement et aménagements du matériel et outillage', 'Agencements et aménagements du matériel et outillage'],
				['2181', 'Installations générales. agencements, aménagement divers', 'Installations générales, agencements, aménagements divers'],
				['23', 'Immobilisations en cours, avantes et acomptes', 'Immobilisations en cours et avances et acomptes'],
				['2461', 'Plantation pérennes sur sol propre', 'Plantations pérennes sur sol propre'],
				['2465', 'Plantation pérennes sur sol d’autrui', 'Plantations pérennes sur sol d’autrui'],
				['281', 'Amortissement des immobilisations corporelles (hors bien vivants)', 'Amortissements des immobilisations corporelles (hors biens vivants)'],
				['2818', 'Autres immobilisations corporelles (hors bien vivants)', 'Autres immobilisations corporelles (hors biens vivants)'],
				['438', 'Organismes sociaux - charges à payer et produit à recevoir', 'Organismes sociaux - charges à payer et produits à recevoir'],
				['4954', 'Opérations faites en commun (autres communautés d’exploitation à objets)', 'Opérations faites en commun (autres communautés d’exploitation à objets particuliers)'],
				['6019', 'Produits oeunologiques', 'Produits œnologiques'],
				['60315', 'Variation stocks produit vétérinaire', 'Variation stocks produits vétérinaires'],
				['604', 'ACHAT D’ANIMAUX', 'Achats d’animaux'],
				['6063', 'Fourniture d’entretien et petit équipement', 'Fournitures d’entretien et de petit équipement'],
				['6185', 'Frais de colloques, séminaires, conférence', 'Frais de colloques, séminaires, conférences'],
				['6284', 'Cotisations Professionnelles (production animales)', 'Cotisations professionnelles (productions animales)'],
				['634', 'Taxe spécifiques sur les produits de l’exploitation', 'Taxes spécifiques sur les produits de l’exploitation'],
				['6357', 'Droits d’enregistrements et de timbres', 'Droits d’enregistrement et de timbre'],
				['686', "Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les\ncharges financières)", 'Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les charges financières)'],
				['687', "Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les\ncharges exceptionnelles)", 'Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les charges exceptionnelles)'],
			],
			'association' => [
				['194', 'Fonds dédiés sur subventions fonctionnement', 'Fonds dédiés sur subventions d’exploitation'],
				['23', 'Immobilisations en cours, avantes et acomptes', 'Immobilisations en cours, avances et acomptes'],
				['6063', 'Fournitures d’entretien et petit équipement', 'Fournitures d’entretien et de petit équipement'],
				['75413', 'Abandons express de revenus ou de produits', 'Abandons exprès de revenus ou de produits'],
				['7718', 'Autres produits exceptionnel sur opération de gestion', 'Autres produits exceptionnels sur opérations de gestion'],
				['789', 'Utilisations fonds reportés et des fonds dédiés', 'Utilisations de fonds reportés et de fonds dédiés'],
				['861', 'Mise à dispositions gratuites de biens', 'Mises à disposition gratuite de biens'],
			],
			'general' => [
				['1518', 'Autres provis ions pour risques', 'Autres provisions pour risques'],
				['1524', "Provisions pour renouvellement des immobilisations - entreprises\nconcessionnaires", 'Provisions pour renouvellement des immobilisations - entreprises concessionnaires'],
				['1638', 'Intérêts courus sur autres emprunts obligat', 'Intérêts courus sur autres emprunts obligataires'],
				['1658', 'Intérêts courus sur dépôts et cautionnem ents reçus', 'Intérêts courus sur dépôts et cautionnements reçus'],
				['174', 'Dettes rattachées à des participations - groupe', 'Dettes rattachées à des participations - hors groupe'],
				['2013', "Frais d'augmentation de capital et d'opérations diverses - fusions, scissions,\ntransformations", 'Frais d\'augmentation de capital et d\'opérations diverses - fusions, scissions, transformations'],
				['205', "Concessions et droits similaires, brevets, licences, marques, procédés, solutions\ninformatiques, droits et valeurs similaires", 'Concessions et droits similaires, brevets, licences, marques, procédés, solutions informatiques, droits et valeurs similaires'],
				['2081', 'Mali de fusion sur actifs incorp orels', 'Mali de fusion sur actifs incorporels'],
				['2183', 'Matériel de bureau et matériel informatiqu', 'Matériel de bureau et matériel informatique'],
				['2676', 'Avanc es consolidables', 'Avances consolidables'],
				['271', "Titres immobilisés autres que les titres immobilisés de l'activité de portefeuille (droit de\npropriété)", 'Titres immobilisés autres que les titres immobilisés de l\'activité de portefeuille (droit de propriété)'],
				['2718', 'Autres ti tres', 'Autres titres'],
				['2722', 'Titres immobilisés (droit de créance)', 'Bons'],
				['2772', 'Actions propres ou pa rts propres en voie d’annulation', 'Actions propres ou parts propres en voie d’annulation'],
				['280', "Amortissements des immobilisations incorporelles et des frais d’établissement (même\nventilation que celle du compte 20)", 'Amortissements des immobilisations incorporelles et des frais d’établissement (même ventilation que celle du compte 20)'],
				['2805', "Concessions et droits similaires, brevets, licences, solutions informatiques,\ndroits et valeurs similaires", 'Concessions et droits similaires, brevets, licences, solutions informatiques, droits et valeurs similaires'],
				['281', 'Autres immobilisations incorporelles', 'Amortissements des immobilisations corporelles (même ventilation que celle du compte 21)'],
				['2812', "Agencements, aménagements de terrains (même ventilation que celle du\ncompte 212)", 'Agencements, aménagements de terrains (même ventilation que celle du compte 212)'],
				['2815', "Installations, matériel et outillage industriels (même ventilation que celle du\ncompte 215)", 'Installations, matériel et outillage industriels (même ventilation que celle du compte 215)'],
				['2967', "Créances rattachées à des participations (même ventilation que celle du compte\n267)", 'Créances rattachées à des participations (même ventilation que celle du compte 267)'],
				['2968', "Créances rattachées à des sociétés en participation (même ventilation que celle\ndu compte 268)", 'Créances rattachées à des sociétés en participation (même ventilation que celle du compte 268)'],
				['2971', "Titres immobilisés autres que les titres immobilisés de l'activité de portefeuille\n(droit de propriété)", 'Titres immobilisés autres que les titres immobilisés de l\'activité de portefeuille (droit de propriété)'],
				['38', "stocks en voie d'acheminement, mis en\ndépôt ou donnés en consignation", 'Stocks en voie d\'acheminement, mis en dépôt ou donnés en consignation'],
				['4047', 'Fournisseurs d\'imm obilisations - Retenues de garantie', 'Fournisseurs d\'immobilisations - Retenues de garantie'],
				['40974', 'Fournisseurs d\'immob ilisations', 'Fournisseurs d\'immobilisations'],
				['4886', 'Charg', 'Charges'],
				['5021', "Actions destinées à être attribuées aux employés et affectées à des plans\ndéterminés", 'Actions destinées à être attribuées aux employés et affectées à des plans déterminés'],
				['5022', "Actions disponibles pour être attribuées aux employés ou pour la régularisation\nd es cours de bourse", 'Actions disponibles pour être attribuées aux employés ou pour la régularisation des cours de bourse'],
				['5088', 'Intérêts courus sur obligations, bons e t valeurs assimilés', 'Intérêts courus sur obligations, bons et valeurs assimilés'],
				['5198', 'Intérêts courus sur concours banca ires courants', 'Intérêts courus sur concours bancaires courants'],
				['608', "regroupement des frais accessoires incorporés aux\nachats", 'Regroupement des frais accessoires incorporés aux achats'],
				['609', "Rabais, remises et ristournes obtenus sur achats (même ventilation que celle du compte\n60)", 'Rabais, remises et ristournes obtenus sur achats (même ventilation que celle du compte 60)'],
				['6281', 'Concours divers (c otisations)', 'Concours divers (cotisations)'],
				['6414', 'ndemnités et avantages divers', 'Indemnités et avantages divers'],
				['651', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques, droits et valeurs similaires", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques, droits et valeurs similaires'],
				['6511', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques'],
				['6518', 'Au tres droits et valeurs similaires', 'Autres droits et valeurs similaires'],
				['6551', 'Quote- part de bénéfice transférée - comptabilité du gérant', 'Quote-part de bénéfice transférée - comptabilité du gérant'],
				['6555', 'Quote- part de perte supportée - comptabilité des associés non gérants', 'Quote-part de perte supportée - comptabilité des associés non gérants'],
				['6583', 'Malis provenant de clauses d’indexatio', 'Malis provenant de clauses d’indexation'],
				['66117', 'Intérêts des dettes r attachées à des participations', 'Intérêts des dettes rattachées à des participations'],
				['6683', "Mali provenant du rachat par l’entité d’actions et obligations émises par elle-\nmême", 'Mali provenant du rachat par l’entité d’actions et obligations émises par elle-même'],
				['672', 'charges sur exercices antérieurs', 'Charges sur exercices antérieurs'],
				['681', "Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les\ncharges d'exploitation)", 'Dotations aux amortissements, aux dépréciations et aux provisions (à inscrire dans les charges d\'exploitation)'],
				['751', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques, droits et valeurs similaires", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques, droits et valeurs similaires'],
				['7511', "Redevances pour concessions, brevets, licences, marques, procédés, solutions\ninformatiques", 'Redevances pour concessions, brevets, licences, marques, procédés, solutions informatiques'],
				['7551', 'Quote- part de perte transférée - comptabilité du gérant', 'Quote-part de perte transférée - comptabilité du gérant'],
				['7555', 'Quote- part de bénéfice attribuée - comptabilité des associés non- gérants', 'Quote-part de bénéfice attribuée - comptabilité des associés non-gérants'],
				['7617', 'Revenus des créance s rattachées à des participations', 'Revenus des créances rattachées à des participations'],
				['7683', "Bonis provenant du rachat par l’entreprise d’actions et d’obligations émises par\nelle-même", 'Bonis provenant du rachat par l’entreprise d’actions et d’obligations émises par elle-même'],
				['772', 'produits sur exercices antérieurs', 'Produits sur exercices antérieurs'],
				['781', "Reprises sur amortissements, dépréciations et provisions (à inscrire dans les produits\nd'exploitation)", 'Reprises sur amortissements, dépréciations et provisions (à inscrire dans les produits d\'exploitation)'],
			],
		];

		$api = \structure\Structure::model()->pdo()->api;

		foreach($labels as $plan => $corrections) {

			foreach($corrections as [$class, $descriptionDelivered, $description]) {

				SchemaLib::exec('
					UPDATE `'.$structureBase.'`.`account` a
					JOIN `'.$structureBase.'`.`financialYear` f ON f.id = a.financialYear
					SET a.description = '.$api->quote($description).'
					WHERE
						f.status = \'open\' AND
						f.plan = \''.$plan.'\' AND
						a.custom = 0 AND
						a.class = \''.$class.'\' AND
						CAST(a.description AS BINARY) = CAST('.$api->quote($descriptionDelivered).' AS BINARY)
				');

			}

		}

	}

	/**
	 * Le mode d'import retenu pour les feuilles de distribution d'une AMAP (`external\SheetMapping`, chantier
	 * ticket-balance, lot amapj), créé vide : rien ne le retenait avant lui.
	 *
	 * Une base en création n'a pas encore sa table du journal, que `getWithoutDatabase()` prend pour
	 * témoin : `initializeStart()` y pose les tables du package juste après, et lèverait sur celle que
	 * cette migration aurait créée.
	 */
	public static function do326(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, \securing\Log::model()->getTable()) === FALSE
			or SchemaLib::hasTable($structureBase, 'externalSheetMapping')
		) {
			return;
		}

		new \ModuleAdministration('external\SheetMapping')->init();

	}

	/**
	 * La feuille de distribution d'AmapJ déposée en .xls (chantier ticket-balance, lot amapj) : `xls` s'ajoute en
	 * fin de liste de `externalFile.type`, `sheet`, `sheets` et `sheet-gap` en fin de `externalDocument.refusal`, et
	 * `externalDocument.sheet` naît à NULL, la feuille dont un document est la vente d'un adhérent. Aucun document
	 * ne porte l'une ou l'autre avant elle, la lecture ne les écrivant qu'à partir de cette version.
	 */
	public static function do325(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		if(
			SchemaLib::hasTable($structureBase, 'externalFile') and
			str_contains(SchemaLib::getColumnType($structureBase, 'externalFile', 'type'), "'xls'") === FALSE
		) {
			new \ModuleAdministration('external\File')->rebuild();
		}

		if(
			SchemaLib::hasTable($structureBase, 'externalDocument') and
			(
				SchemaLib::hasColumn($structureBase, 'externalDocument', 'sheet') === FALSE
				or str_contains(SchemaLib::getColumnType($structureBase, 'externalDocument', 'refusal'), "'sheet-gap'") === FALSE
			)
		) {
			new \ModuleAdministration('external\Document')->rebuild();
		}

	}

	/**
	 * Le compte 44585 « TVA déduite sur facture non réglée » entre au plan de chaque exercice, clos compris et quelle que
	 * soit la tenue, pour qu'un changement de configuration le trouve déjà là (décidé le 2026-11-23). Le plan d'une
	 * structure ne repart du générique qu'à son premier exercice et ne suit pas ses ajouts : le plan générique le reçoit à
	 * part, en base commune (migration/2026-11-23-compte-tva-deduite-non-reglee.md).
	 *
	 * Les valeurs sont écrites en clair : le code ouvert ne nomme pas les classes comptables, et une migration garde les
	 * valeurs de son époque. Le plan générique se joue avant elle : un premier exercice créé entre les deux en
	 * repartirait sans le 44585, qu'elle ne reposerait plus. Le plan association ne porte aucun sous-compte du 4458
	 * et est sauté, comme un exercice au plan vide, dont l'auteur des comptes manque et qui recevra le plan générique
	 * entier. Le compte prend pour auteur celui du premier compte de
	 * l'exercice, la migration n'ayant pas d'utilisateur connecté.
	 *
	 * Idempotente par l'index unique (financialYear, class) : un 44585 déjà au plan, y compris créé par la structure, est
	 * laissé tel quel.
	 */
	public static function do324(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'account') === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYear') === FALSE
		) {
			return;
		}

		SchemaLib::exec('
			INSERT IGNORE INTO `'.$structureBase.'`.`account` (class, description, visible, custom, status, financialYear, createdAt, createdBy)
			SELECT
				\'44585\',
				\'TVA déduite sur facture non réglée\',
				1,
				0,
				\'active\',
				f.id,
				NOW(),
				(SELECT a.createdBy FROM `'.$structureBase.'`.`account` a WHERE a.financialYear = f.id ORDER BY a.id LIMIT 1)
			FROM `'.$structureBase.'`.`financialYear` f
			WHERE
				f.plan IN (\'agricultural\', \'general\') AND
				EXISTS (SELECT 1 FROM `'.$structureBase.'`.`account` a WHERE a.financialYear = f.id)
			ORDER BY f.id
		');

	}

	/**
	 * Ce que la comptabilisation d'une déclaration de TVA a écrit (`vat\Declaration.liquidatedByClosing`) : la taxe seule
	 * quand le virement de TVA de la clôture tenait déjà lieu de liquidation. La colonne naît vide, ce qui se lit comme une
	 * liquidation écrite : c'est ce qu'a fait toute comptabilisation antérieure.
	 */
	public static function do323(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'vatDeclaration') === FALSE
			or SchemaLib::hasColumn($structureBase, 'vatDeclaration', 'liquidatedByClosing')
		) {
			return;
		}

		new \ModuleAdministration('vat\Declaration')->rebuild();

	}

	/**
	 * L'import FEC qui a écrit chaque ligne (`journal\Operation.import`, chantier import-fec-libre-service, lot L1-1),
	 * pour qu'un import se retire par ses seules lignes. La colonne naît vide : les lignes des imports déjà faits restent
	 * sans lien (décidé le 2026-11-22), leur import ne se retrouvant pas à coup sûr quand deux imports du même exercice
	 * se sont écrits ensemble.
	 */
	public static function do322(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'journalOperation') === FALSE
			or SchemaLib::hasColumn($structureBase, 'journalOperation', 'import')
		) {
			return;
		}

		new \ModuleAdministration('journal\Operation')->rebuild();

	}

	/**
	 * Les contrôles et la reprise des demandes d'aide comptable quittent le schéma (décidé le 2026-11-21) : leurs six
	 * tables, et le résultat et le total lus à la main sur un bilan scanné (`helpFile.statementResult`,
	 * `statementTotal`), que plus aucun code ne lit. Les pièces, les messages et les exercices d'une demande restent.
	 */
	public static function do321(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		// Les tables qui citent les autres partent avant elles : une proposition cite son contrôle, un contrôle et
		// un import leur lancement, une étape son import.
		foreach(['helpProposal', 'helpCheck', 'helpStep', 'helpImport', 'helpRun', 'helpGap'] as $table) {
			SchemaLib::exec('DROP TABLE IF EXISTS `'.$structureBase.'`.`'.$table.'`');
		}

		foreach(['statementResult', 'statementTotal'] as $column) {

			if(
				SchemaLib::hasTable($structureBase, 'helpFile')
				and SchemaLib::hasColumn($structureBase, 'helpFile', $column)
			) {
				SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`helpFile` DROP COLUMN '.$column.', ALGORITHM=INSTANT');
			}

		}

	}

	/**
	 * La boite à outils de la structure (package `toolbox`) quitte la base commune pour la sienne (chantier
	 * open-source, lot 8-6c1), avec ses identifiants, que les échéances du planning, les photos d'entretien et les
	 * ventes de paniers citent.
	 *
	 * Les tailles, les semaines et les lignes d'un plan de paniers ne portent pas de colonne `structure` : elles se
	 * recopient par leur parent, du plan vers la ligne.
	 */
	public static function do320(\structure\Structure $eStructure, string $base, string $structureBase) {

		$plans = 'SELECT id FROM `'.$base.'`.`toolboxCompositionPlan` WHERE structure = '.(int)$eStructure['id'];
		$formulas = 'SELECT id FROM `'.$base.'`.`toolboxCompositionFormula` WHERE plan IN ('.$plans.')';
		$weeks = 'SELECT id FROM `'.$base.'`.`toolboxCompositionWeek` WHERE formula IN ('.$formulas.')';

		self::copyFromCommon($eStructure, $base, $structureBase, [
			'toolbox\CompositionPlan' => 'toolboxCompositionPlan',
			'toolbox\CompositionSpecies' => 'toolboxCompositionSpecies',
			'toolbox\CompositionFormula' => 'toolboxCompositionFormula',
			'toolbox\CompositionWeek' => 'toolboxCompositionWeek',
			'toolbox\CompositionLine' => 'toolboxCompositionLine',
			'toolbox\Equipment' => 'toolboxEquipment',
			'toolbox\EquipmentReading' => 'toolboxEquipmentReading',
			'toolbox\Gauge' => 'toolboxGauge',
			'toolbox\Maintenance' => 'toolboxMaintenance',
			'toolbox\MaintenanceConfiguration' => 'toolboxMaintenanceConfiguration',
			'toolbox\MaintenanceDone' => 'toolboxMaintenanceDone',
			'toolbox\Rain' => 'toolboxRain',
			'toolbox\WaterConfiguration' => 'toolboxWaterConfiguration',
			'toolbox\WaterMeter' => 'toolboxWaterMeter',
			'toolbox\WaterReading' => 'toolboxWaterReading',
		], [
			'toolboxCompositionFormula' => 'plan IN ('.$plans.')',
			'toolboxCompositionWeek' => 'formula IN ('.$formulas.')',
			'toolboxCompositionLine' => 'week IN ('.$weeks.')',
		]);

	}

	/**
	 * Le compte de reversement de Ouvretaferme quitte le schéma des cahiers de caisse (chantier stripe, lot E3a-schema) :
	 * `cashRegister.stripeExpress` et `cashTransaction.stripeExpress`, que plus aucun code ne lit depuis le lot E2. Un
	 * cahier relié au seul compte de reversement n'importait déjà plus rien et garde ses opérations.
	 */
	public static function do319(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		$database = \structure\Structure::model()->pdo();

		if(
			SchemaLib::hasTable($structureBase, 'cashTransaction')
			and SchemaLib::hasColumn($structureBase, 'cashTransaction', 'stripeExpress')
		) {

			// La colonne est le seul endroit où se lit qu'une opération vient du compte de reversement : une seule ligne
			// qui la porte suffit à ce que son retrait efface une provenance qu'aucun autre champ ne garde.
			$number = (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$structureBase.'`.`cashTransaction` WHERE stripeExpress IS NOT NULL');

			if($number > 0) {
				throw new \Exception('Structure #'.$eStructure['id'].' : '.$number.' opération(s) de cahier de caisse viennent du compte de reversement, la migration 319 ne retire pas cashTransaction.stripeExpress');
			}

			SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`cashTransaction` DROP COLUMN stripeExpress');

		}

		// Sans clause ALGORITHM : MySQL refuse INSTANT sur une colonne que porte un index, ici le UNIQUE de la colonne,
		// qui part avec elle.
		if(
			SchemaLib::hasTable($structureBase, 'cashRegister')
			and SchemaLib::hasColumn($structureBase, 'cashRegister', 'stripeExpress')
		) {
			SchemaLib::exec('ALTER TABLE `'.$structureBase.'`.`cashRegister` DROP COLUMN stripeExpress');
		}

	}

	/**
	 * Les notifications du compte de reversement de Ouvretaferme (`payment-express`), que plus aucun code ne sait
	 * afficher depuis le retrait du compte (chantier stripe, lot E2-reversement) : le centre de notifications
	 * lèverait sur la première qui reste. Les membres qui en avaient de non vues perdent autant au compteur de la
	 * cloche, qui ne compte que les moins de trente jours (`NotificationLib::countUnseen()`).
	 */
	public static function do318(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'notification') === FALSE
		) {
			return;
		}

		$database = \structure\Structure::model()->pdo();

		$unseen = $database->select('SELECT user, COUNT(*) AS number FROM `'.$structureBase.'`.`notification` WHERE type = \'payment-express\' AND seenAt IS NULL AND createdAt > NOW() - INTERVAL '.\notification\NotificationSetting::DAYS.' DAY GROUP BY user')->fetchAll();

		SchemaLib::exec('DELETE FROM `'.$structureBase.'`.`notification` WHERE type = \'payment-express\'');

		// Le +1 du compteur suit la notification hors de sa transaction : un compteur peut donc porter moins que
		// les non vues, et la colonne non signée refuserait de passer sous zéro, ce qui ferait échouer la migration
		// de toute la structure. Un tel compteur reste tel quel, la cloche le recale à la visite suivante.
		foreach($unseen as ['user' => $user, 'number' => $number]) {
			SchemaLib::exec('UPDATE `'.$base.'`.`structureMember` SET notificationsUnseen = notificationsUnseen - '.(int)$number.' WHERE structure = '.(int)$eStructure['id'].' AND user = '.(int)$user.' AND notificationsUnseen >= '.(int)$number);
		}

	}

	/**
	 * Le justificatif lu comme une relance de fournisseur (`proof\Proof.nature`, chantier pieces-justificatives,
	 * lot relance-fournisseur) : `reminder` s'ajoute en fin de liste de l'enum. Aucun justificatif ne la porte
	 * avant elle, la lecture ne l'écrivant qu'à partir de cette version.
	 */
	public static function do317(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'reminder'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le justificatif lu comme une remise de chèques à la banque (`proof\Proof.nature`, chantier
	 * pieces-justificatives, lot remise-cheques) : `cheque-deposit` s'ajoute en fin de liste de l'enum. Aucun
	 * justificatif ne la porte avant elle, la lecture ne l'écrivant qu'à partir de cette version.
	 */
	public static function do316(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'cheque-deposit'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le justificatif lu comme un paiement d'impôt (`proof\Proof.nature`, chantier pieces-justificatives, lot
	 * paiement-impot) : `tax-payment` s'ajoute en fin de liste de l'enum. Aucun justificatif ne la porte avant
	 * elle, la lecture ne l'écrivant qu'à partir de cette version.
	 */
	public static function do315(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'tax-payment'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * La référence de la liasse (`account\Configuration.taxReturnRof`, chantier partenaire-edi, lot 2065-2033 b) naît à
	 * NULL : NULL vaut la ROF de la dernière liasse acceptée de même préfixe, sinon BA1 ou IS1, donc aucune structure
	 * n'a de valeur à reprendre.
	 */
	public static function do314(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'accountConfiguration') === FALSE
			or SchemaLib::hasColumn($structureBase, 'accountConfiguration', 'taxReturnRof')
		) {
			return;
		}

		new \ModuleAdministration('account\Configuration')->rebuild();

	}

	/**
	 * Le choix de la base de prix d'une commande lue (`external\Document.pricing`) et le montant hors taxes imprimé
	 * d'une ligne sans taux (`external\Line.amountExcludingVatPrinted`), chantier ticket-balance, lot base-de-calcul.
	 * Les deux colonnes naissent à NULL, qui vaut le comportement d'avant elles : aucun choix offert, et aucune ligne
	 * lue avant elles ne garde de montant hors taxes.
	 */
	public static function do313(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		if(
			SchemaLib::hasTable($structureBase, 'externalDocument') and
			SchemaLib::hasColumn($structureBase, 'externalDocument', 'pricing') === FALSE
		) {
			new \ModuleAdministration('external\Document')->rebuild();
		}

		if(
			SchemaLib::hasTable($structureBase, 'externalLine') and
			SchemaLib::hasColumn($structureBase, 'externalLine', 'amountExcludingVatPrinted') === FALSE
		) {
			new \ModuleAdministration('external\Line')->rebuild();
		}

	}

	/**
	 * L'échéancier (`proof\Proof.nature`, chantier pieces-justificatives, lot echeanciers) : `payment-schedule` s'ajoute
	 * en fin de liste de l'enum, `installments` naît à NULL et `installments` s'ajoute en fin de `doubted`. Aucun
	 * justificatif ne porte l'un ou l'autre avant elle, la lecture ne les écrivant qu'à partir de cette version.
	 */
	public static function do312(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasColumn($structureBase, 'proof', 'installments')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le plan de la structure (package `map`) quitte la base commune pour la sienne (chantier open-source, lot 8-5c) :
	 * ses zones, ses parcelles, ses planches et leur tracé, son relief, son décor et les modèles 3D qu'elle a importés,
	 * et sa configuration, qui porte ses saisons. Les identifiants sont conservés, que les emplacements des séries et les
	 * pluviomètres citent.
	 *
	 * Les modèles importés gardent leur file de modération dans la base commune (`reference\MapDecorUpload`), que l'équipe
	 * lit d'un seul écran : chaque envoi à examiner ou examiné y reçoit sa ligne, une fois, la contrainte d'unicité
	 * écartant un second passage. La table vient de `migration/2026-11-13-file-moderation-modeles-3d.php`, joué avant.
	 */
	public static function do311(\structure\Structure $eStructure, string $base, string $structureBase) {

		// La file vit dans la base commune, que seul son script crée : sans elle, la reprise des envois lèverait une erreur
		// SQL sans dire quoi jouer, et un retour muet laisserait la file vide pour de bon, la migration une fois passée.
		if(SchemaLib::hasTable($base, 'referenceMapDecorUpload') === FALSE) {
			throw new \Exception('Table referenceMapDecorUpload absente de '.$base.' : jouer migration/2026-11-13-file-moderation-modeles-3d.md avant la migration 311');
		}

		self::copyFromCommon($eStructure, $base, $structureBase, [
			'map\Bed' => 'mapBed',
			'map\Configuration' => 'mapConfiguration',
			'map\Decor' => 'mapDecor',
			'map\DecorBuilding' => 'mapDecorBuilding',
			'map\DecorLayer' => 'mapDecorLayer',
			'map\DecorObject' => 'mapDecorObject',
			'map\DecorUpload' => 'mapDecorUpload',
			'map\Draw' => 'mapDraw',
			'map\Plot' => 'mapPlot',
			'map\Relief' => 'mapRelief',
			'map\Zone' => 'mapZone',
		]);

		if(SchemaLib::hasDatabase($structureBase) === FALSE or SchemaLib::hasTable($structureBase, 'mapDecorUpload') === FALSE) {
			return;
		}

		$from = '`'.$structureBase.'`.`mapDecorUpload`';
		$to = '`'.$base.'`.`referenceMapDecorUpload`';

		// Ce que la file montrait avant le départ des envois : à examiner tant que le fichier est là, examiné une fois
		// retiré ou gardé avec son fichier, au dernier geste de l'équipe, la sélection venant après le premier examen.
		SchemaLib::exec('
			INSERT IGNORE INTO '.$to.' (structure, upload, shared, status, createdAt, examinedAt)
			SELECT
				structure,
				id,
				sharedAt IS NOT NULL,
				IF(status = \'new\', \'waiting\', \'examined\'),
				createdAt,
				IF(status = \'new\', NULL, GREATEST(moderatedAt, COALESCE(chosenAt, moderatedAt)))
			FROM '.$from.'
			WHERE
				structure = '.(int)$eStructure['id'].' AND
				(status = \'withdrawn\' OR hash IS NOT NULL)
			ORDER BY id
		');

	}

	/**
	 * Le justificatif lu comme un appel de cotisations sociales (`proof\Proof.nature`, chantier pieces-justificatives,
	 * lot cotisation-msa) : `social-contribution` s'ajoute en fin de liste de l'enum, et `associate` naît à NULL. Aucun
	 * justificatif ne porte l'une ou l'autre avant elle, la lecture ne les écrivant qu'à partir de cette version.
	 */
	public static function do310(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasColumn($structureBase, 'proof', 'associate')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Les itinéraires techniques de la structure, leurs cultures, leurs interventions et leurs variétés (package
	 * `sequence`) quittent la base commune pour la sienne (chantier open-source, lot 8-5c), avec leurs identifiants,
	 * que les séries, les cultures et les photos citent.
	 */
	public static function do309(\structure\Structure $eStructure, string $base, string $structureBase) {

		self::copyFromCommon($eStructure, $base, $structureBase, [
			'sequence\Sequence' => 'sequence',
			'sequence\Crop' => 'sequenceCrop',
			'sequence\Flow' => 'sequenceFlow',
			'sequence\Slice' => 'sequenceSlice',
		]);

	}

	/**
	 * Le reste à régler d'un justificatif, net de l'acompte que la pièce déduit de son TTC (`proof\Proof.amountDueForPayment`,
	 * chantier pieces-justificatives, lot montant-a-regler), et son doute (`AMOUNT_DUE`, en fin de liste de
	 * `doubted`). La colonne naît à NULL : aucune lecture faite avant elle ne relevait l'acompte, la reprise
	 * de `migration/2026-11-11-justificatifs-reste-a-regler.md` la remplit.
	 */
	public static function do308(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasColumn($structureBase, 'proof', 'amountDueForPayment')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le justificatif lu comme un avis de versement (`proof\Proof.nature`, chantier pieces-justificatives, lot
	 * avis-versement) : `payment-notice` s'ajoute en fin de liste de l'enum. Aucun justificatif ne la porte avant
	 * elle, la lecture ne l'écrivant qu'à partir de cette version.
	 */
	public static function do307(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'payment-notice'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le justificatif lu comme un retrait ou une remise d'espèces à la banque (`proof\Proof.nature`, chantier
	 * pieces-justificatives, lot especes) : `cash-withdrawal` et `cash-deposit` s'ajoutent en fin de liste de
	 * l'enum. Aucun justificatif ne les porte avant elle, la lecture ne les écrivant qu'à partir de cette version.
	 */
	public static function do306(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'cash-withdrawal'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Les espèces, les variétés et le travail de la structure (packages `plant` et `work`) quittent la base
	 * commune pour la sienne (chantier open-source, lot 8-4c2b), avec leurs identifiants, que les séries, les
	 * produits et les tâches citent. Les variétés réservées 1 et 2, sans structure, ne suivent pas la
	 * recopie : elles s'écrivent ensuite depuis le code, qui seul les définit, pour qu'une base restée en
	 * arrière les reçoive aussi une fois les tables communes retirées.
	 */
	public static function do305(\structure\Structure $eStructure, string $base, string $structureBase) {

		self::copyFromCommon($eStructure, $base, $structureBase, [
			'plant\Plant' => 'plant',
			'plant\Variety' => 'plantVariety',
			'plant\Size' => 'plantSize',
			'plant\Forecast' => 'plantForecast',
			'plant\VarietyRating' => 'plantVarietyRating',
			'work\Action' => 'workAction',
			'work\Category' => 'workCategory',
			'work\Method' => 'workMethod',
			'work\Supplier' => 'workSupplier',
			'work\Tool' => 'workTool',
		]);

		// Une structure sans base n'a rien à recevoir, et `SHOW TABLES` lève sur une base absente.
		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		// Une base en création n'a pas encore ses tables : `StructureLib::create()` pose les variétés
		// réservées après les avoir créées, et relève ses compteurs lui-même.
		if(SchemaLib::hasTable($structureBase, \plant\Variety::model()->getTable())) {
			\structure\StructureLib::raiseOwnedIds($structureBase);
			\plant\VarietyLib::createReserved();
		}

	}

	/**
	 * Le choix d'un GAEC assujetti pour l'autoconsommation de ses associés (`financialYear\FinancialYear.selfConsumptionVat`,
	 * chantier tva-autoconsommation, lot 1) : dispense avec reversement, ou livraison à soi-même. La colonne naît
	 * vide, qui vaut « pas encore choisi » : aucun exercice n'avait à répondre avant elle.
	 */
	public static function do304(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYear') === FALSE
			or SchemaLib::hasColumn($structureBase, 'financialYear', 'selfConsumptionVat')
		) {
			return;
		}

		new \ModuleAdministration('financialYear\FinancialYear')->rebuild();

	}

	/**
	 * La TVA déduite rendue sur l'autoconsommation de l'exploitant (`financialYear\SelfConsumptionReversal`,
	 * chantier tva-autoconsommation, lot 1), créée vide : rien ne s'y saisissait avant elle.
	 */
	public static function do303(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYearSelfConsumptionReversal')
		) {
			return;
		}

		new \ModuleAdministration('financialYear\SelfConsumptionReversal')->init();

	}

	/**
	 * La valeur de l'autoconsommation déclarée par client, taux et période (`financialYear\SelfConsumption`,
	 * chantier tva-autoconsommation, lot 1), créée vide : la valeur se lisait jusqu'ici dans le prix de vente.
	 */
	public static function do302(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYearSelfConsumption')
		) {
			return;
		}

		new \ModuleAdministration('financialYear\SelfConsumption')->init();

	}

	/**
	 * Le numéro propre d'un tiers passe de 8 caractères à 8 à 10 (`thirdParty\ThirdParty`, chantier
	 * longueur-compte-tiers, décidé le 2026-11-07). La colonne est déjà un `varchar(255)` : la borne ne vit
	 * que dans le modèle, et la reconstruction ne change ni le type ni une ligne. Tous les numéros existants
	 * ont 8 caractères et restent valides.
	 */
	public static function do301(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'thirdParty') === FALSE
		) {
			return;
		}

		new \ModuleAdministration('thirdParty\ThirdParty')->rebuild();

	}

	/**
	 * Ce que la lecture d'un justificatif n'a pas pu confirmer (`proof\Proof`, chantier
	 * pieces-justificatives, lot nom-douteux, décidé le 2026-11-06) : le nom lu que rien ne confirme, gardé à
	 * part (`thirdPartyNameDoubtful`), le SIRET lu (`siret`) et les valeurs écartées (`doubted`). Trois
	 * colonnes neuves, vides ou à zéro : la reprise est `migration/2026-11-06-justificatifs-nom-douteux.md`.
	 */
	public static function do300(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasColumn($structureBase, 'proof', 'doubted')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Les index des justificatifs par SIREN et par numéro de TVA lus (`proof\Proof`, chantier
	 * pieces-justificatives, lot tiers-par-siren) : un justificatif lu reconnaît son tiers par les autres
	 * justificatifs du même SIREN (`MatchLib::getByProofs()`). Posés après `thirdPartyName`,
	 * ils décalent la numérotation des suivants, et `createdBy` passe de `proof_index_9` à `proof_index_11`.
	 */
	public static function do299(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasIndex($structureBase, 'proof', 'proof_index_11')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * La fin de conservation d'un justificatif se compte de son dépôt (`proof\Proof.expiresAt`, chantier
	 * pieces-justificatives, lot conservation-depot, décidé le 2026-11-05) : deux ans avec Gestion, dix avec
	 * Pilotage, et le passage à Pilotage y porte les fichiers déjà déposés. L'offre ne se lit pas d'ici, la
	 * migration étant publiée et les abonnements non : la reprise prend dix ans depuis `retentionDate`, ce
	 * qu'a toute structure tant que dure la gratuité, et une base migrée plus tard ne perd aucun fichier
	 * qu'elle aurait gardé. Toutes les lignes la reçoivent, effacées comprises, puis la colonne refuse NULL.
	 * Elle ne se joue que tant que la colonne admet NULL : rejouée, elle ne touche plus une date que l'offre
	 * a posée depuis.
	 */
	public static function do298(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::isNullable($structureBase, 'proof', 'expiresAt') === FALSE
		) {
			return;
		}

		$database = \structure\Structure::model()->pdo();

		$tableProof = $database->api->field($structureBase).'.'.$database->api->field('proof');

		SchemaLib::exec('UPDATE '.$tableProof.' SET expiresAt = DATE_ADD(retentionDate, INTERVAL 10 YEAR)');

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le mode de règlement que la pièce imprime (`proof\Proof`, `paymentMethod`, chantier pieces-justificatives, lot
	 * mode-reglement), et sa correction à la main, ajoutée en fin du `set` `edited` pour que les valeurs déjà écrites
	 * gardent leur sens. Vide sur tout justificatif déjà lu : aucun n'est relu d'office.
	 */
	public static function do297(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasColumn($structureBase, 'proof', 'paymentMethod')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le meublé de tourisme classé et les chambres d'hôtes se séparent des services (chantier multi-activites,
	 * bout 13) : `commercial-furnished-classified` s'ajoute après `commercial-furnished` dans la catégorie d'un
	 * compte, de sa part partagée, d'une immobilisation et d'une année saisie. Aucune ligne ne change : les comptes
	 * déjà en services y restent, la structure les reclasse si elle le veut.
	 */
	public static function do296(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		if(
			SchemaLib::hasTable($structureBase, 'account') and
			str_contains(SchemaLib::getColumnType($structureBase, 'account', 'incomeCategory'), "'commercial-furnished-classified'") === FALSE
		) {
			new \ModuleAdministration('account\Account')->rebuild();
		}

		if(
			SchemaLib::hasTable($structureBase, 'assetAncillary') and
			str_contains(SchemaLib::getColumnType($structureBase, 'assetAncillary', 'incomeCategory'), "'commercial-furnished-classified'") === FALSE
		) {
			new \ModuleAdministration('asset\Ancillary')->rebuild();
		}

		if(
			SchemaLib::hasTable($structureBase, 'financialYearIncome') and
			str_contains(SchemaLib::getColumnType($structureBase, 'financialYearIncome', 'incomeCategory'), "'commercial-furnished-classified'") === FALSE
		) {
			new \ModuleAdministration('financialYear\Income')->rebuild();
		}

	}

	/**
	 * La colonne du justificatif autoliquidé (`proof\Proof`, `vatAutoLiquidation`, chantier pieces-justificatives,
	 * lot autoliquidation), à FALSE sur tout justificatif déjà lu : aucun n'est relu d'office.
	 */
	public static function do295(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasColumn($structureBase, 'proof', 'vatAutoLiquidation')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Les seuils des justificatifs ne signalent plus rien par défaut (décidé le 2026-11-04, `ProofSetting::ACCOUNT_SHARE`) :
	 * une ligne de configuration qui porte encore les anciennes valeurs par défaut, sans que personne ne les ait réglées,
	 * passe aux nouvelles. Un réglage fait par la structure garde sa date, et ses valeurs restent.
	 */
	public static function do294(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'accountConfiguration') === FALSE
		) {
			return;
		}

		SchemaLib::exec('UPDATE `'.$structureBase.'`.`accountConfiguration` SET proofMissingThreshold = 0, proofAccountShare = 0, proofAccountAmount = 0 WHERE proofThresholdsUpdatedAt IS NULL AND proofMissingThreshold = 2000 AND proofAccountShare = 10 AND proofAccountAmount = 500');

	}

	/**
	 * Le domaine d'un site n'est plus que dans l'annuaire (`reference\WebsiteDomain`), seul à pouvoir être unique sur tout
	 * le parc (lot 8-3 ter). Les colonnes partent sans recopie : l'annuaire a reçu chaque écriture depuis le lot 8-3a.
	 */
	public static function do293(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'website') === FALSE
			or SchemaLib::hasColumn($structureBase, 'website', 'internalDomain') === FALSE
		) {
			return;
		}

		new \ModuleAdministration('website\Website')->rebuild();

	}

	/**
	 * Les sites internet passent dans la base de leur structure (chantier open-source, lot 8-3b). L'annuaire et les
	 * catalogues restent communs (`reference\WebsiteDomain`, `WebsiteDesign`, `WebsiteTemplate`, lot 8-3a). Le numéro d'un
	 * site reste celui de sa ligne d'annuaire, que la recopie garde.
	 */
	public static function do292(\structure\Structure $eStructure, string $base, string $structureBase) {

		self::copyFromCommon($eStructure, $base, $structureBase, [
			'website\Website' => 'website',
			'website\Webpage' => 'websiteWebpage',
			'website\Menu' => 'websiteMenu',
			'website\News' => 'websiteNews',
			'website\Contact' => 'websiteContact'
		]);

	}

	/**
	 * La vue qu'un membre a choisie dans le menu du titre d'un bloc (`dashboard\Preference.view`, chantier
	 * dashboard, lot L151). Elle naît vide, qui vaut la première vue que le bloc déclare : c'était celle
	 * de chaque visite avant elle.
	 */
	public static function do291(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'dashboardPreference') === FALSE
			or SchemaLib::hasColumn($structureBase, 'dashboardPreference', 'view')
		) {
			return;
		}

		new \ModuleAdministration('dashboard\Preference')->rebuild();

	}

	/**
	 * La liasse fiscale en EDI-TDFC (`edi\Transmission`, chantier partenaire-edi, lot TDFC-socle) : l'envoi
	 * désigne l'exercice de sa liasse (`financialYear`, indexée), sa déclaration de TVA devient facultative, et
	 * le type gagne `tax-return` en fin de liste. La ROF plus longue d'une liasse ne change pas la colonne,
	 * `text8` étant toujours un `varchar(255)` : sa longueur ne se lit que dans le modèle. Les envois existants
	 * sont tous de la TVA, gardent leur déclaration et restent sans exercice.
	 */
	public static function do290(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'ediTransmission') === FALSE
			or (
				SchemaLib::hasColumn($structureBase, 'ediTransmission', 'financialYear')
				and str_contains(SchemaLib::getColumnType($structureBase, 'ediTransmission', 'type'), "'tax-return'")
			)
		) {
			return;
		}

		new \ModuleAdministration('edi\Transmission')->rebuild();

	}

	/**
	 * Les noms qu'un membre donne aux colonnes de son tableau de bord (`dashboard\PreferenceColumn`, chantier
	 * dashboard, lot L150), une ligne par colonne renommée : la table naît vide.
	 */
	public static function do289(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, \securing\Log::model()->getTable()) === FALSE
			or SchemaLib::hasTable($structureBase, 'dashboardPreferenceColumn')
		) {
			return;
		}

		new \ModuleAdministration('dashboard\PreferenceColumn')->init();

	}

	/**
	 * La colonne où un membre range un bloc de son tableau de bord (`dashboard\Preference.column`, chantier
	 * dashboard, lot L150). Elle naît vide, qui vaut la colonne que le bloc déclare : aucun bloc n'était
	 * déplacé avant elle.
	 */
	public static function do288(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'dashboardPreference') === FALSE
			or SchemaLib::hasColumn($structureBase, 'dashboardPreference', 'column')
		) {
			return;
		}

		new \ModuleAdministration('dashboard\Preference')->rebuild();

	}


	/**
	 * Le rapprochement SumUp par la somme (`cash\Transaction.reconciliation`, chantier ticket-balance, lot
	 * sumup-eclatement) : `sum` s'ajoute en fin de liste de l'enum. Aucune transaction ne la porte avant elle,
	 * `TransactionLib::reconciliateWaitingBySum()` ne l'écrivant qu'à partir de cette version.
	 */
	public static function do287(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'cashTransaction') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'cashTransaction', 'reconciliation'), "'sum'")
		) {
			return;
		}

		new \ModuleAdministration('cash\Transaction')->rebuild();

	}

	/**
	 * La proposition acceptée (`proof\Suggestion.status`, valeur `accepted` ajoutée en fin de liste de
	 * l'enum) : elle reste après le rattachement qu'elle a fait, que le registre des justificatifs
	 * distingue ainsi d'un rattachement à la main. Aucune proposition ne la porte avant elle.
	 */
	public static function do286(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proofSuggestion') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proofSuggestion', 'status'), "'accepted'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Suggestion')->rebuild();

	}

	/**
	 * Le justificatif dont l'offre fermait la lecture au dépôt (`proof\Proof.reading`, chantier
	 * pieces-justificatives, lot analyse-pilotage) : `locked` s'ajoute en fin de liste de l'enum. Aucun
	 * justificatif ne la porte avant elle, `ReadLib::push()` ne l'écrivant qu'à partir de cette version.
	 */
	public static function do285(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'reading'), "'locked'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Le nombre de parts ou d'actions qu'une structure détient dans une filiale (`taxReturn\Subsidiary.shares`,
	 * chantier liasse-fiscale, lot 2143, bout 4), que demande la 2154. La colonne naît vide : aucune fiche ne le
	 * portait avant elle.
	 */
	public static function do284(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'taxReturnSubsidiary') === FALSE
			or SchemaLib::hasColumn($structureBase, 'taxReturnSubsidiary', 'shares')
		) {
			return;
		}

		new \ModuleAdministration('taxReturn\Subsidiary')->rebuild();

	}

	/**
	 * Les index des dotations aux amortissements par fiche et par exercice (`asset\Amortization`, `["asset"]` et
	 * `["financialYear"]`, chantier cession-immo, lot L36) : la fiche délègue ses dotations par `asset`
	 * (`AssetLib::getById()`, `Asset::getSelection()`), la clôture et la liasse les lisent par
	 * exercice (`AssetLib::amortizeAll()`, `FinancialYearLib::getDatesLock()` et `delete()`, `TaxReturnLib`,
	 * `AncillaryResultLib`).
	 */
	public static function do283(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'assetAmortization') === FALSE
			or SchemaLib::hasIndex($structureBase, 'assetAmortization', 'assetAmortization_index_1')
		) {
			return;
		}

		new \ModuleAdministration('asset\Amortization')->rebuild();

	}

	/**
	 * La fin de conservation du fichier d'un justificatif (`proof\Proof.expiresAt`, chantier
	 * pieces-justificatives, lot conservation), que l'offre fixe au dépôt : fin de l'exercice qui contient
	 * `retentionDate`, plus 10 ans avec Pilotage. L'offre au jour du dépôt n'a jamais été notée, et la
	 * reprise prend la plus longue, décidé le 2026-11-01 : c'est celle que toute structure a tant que les
	 * abonnements ne s'évaluent pas, et une base migrée plus tard ne perd ainsi aucun fichier qu'elle
	 * aurait gardé. Elle reprend la règle de `ProofLib::getExpiresAt()` sans l'appeler, la migration étant
	 * publiée et les justificatifs non. Sans exercice qui couvre `retentionDate`, la date reste vide et se
	 * pose à la création de l'exercice. L'écriture ne touche qu'une date encore vide, et se rejoue donc
	 * à chaque passage : une reprise interrompue reprend où elle s'est arrêtée.
	 */
	public static function do282(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasTable($structureBase, 'financialYear') === FALSE
		) {
			return;
		}

		// Le modèle refuse NULL depuis do298 : une base qui n'a pas encore la colonne la reçoit déjà posée
		if(SchemaLib::hasColumn($structureBase, 'proof', 'expiresAt') === FALSE) {
			new \ModuleAdministration('proof\Proof')->rebuild(['expiresAt' => new \Sql('DATE_ADD(retentionDate, INTERVAL 10 YEAR)')]);
		}

		$database = \structure\Structure::model()->pdo();

		$tableProof = $database->api->field($structureBase).'.'.$database->api->field('proof');
		$tableFinancialYear = $database->api->field($structureBase).'.'.$database->api->field('financialYear');

		SchemaLib::exec('UPDATE '.$tableProof.' p JOIN '.$tableFinancialYear.' f ON p.retentionDate BETWEEN f.startDate AND f.endDate SET p.expiresAt = DATE_ADD(f.endDate, INTERVAL 10 YEAR) WHERE p.expiresAt IS NULL');

	}

	/**
	 * L'équipe et le temps de travail (`hr\Teammate`, `hr\Presence`, `hr\Contract`, `hr\Absence`,
	 * `hr\WorkingTime`) quittent la base commune pour celle de leur structure (chantier open-source, lot 8-2c),
	 * avec leurs identifiants, que les contrats (`Contract.presence`), les notifications d'absence et les
	 * adresses citent.
	 */
	public static function do281(\structure\Structure $eStructure, string $base, string $structureBase) {

		self::copyFromCommon($eStructure, $base, $structureBase, [
			'hr\Teammate' => 'hrTeammate',
			'hr\Presence' => 'hrPresence',
			'hr\Contract' => 'hrContract',
			'hr\Absence' => 'hrAbsence',
			'hr\WorkingTime' => 'hrWorkingTime'
		]);

	}

	/**
	 * Le justificatif lu comme un autre document, devis ou bon de livraison (`proof\Proof.nature`, chantier
	 * pieces-justificatives, lot lecture partielle) : `other` s'ajoute en fin de liste de l'enum. Aucun
	 * justificatif ne la porte avant elle, la lecture ne l'écrivant qu'à partir de cette version.
	 */
	public static function do280(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'proof', 'nature'), "'other'")
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * La ligne d'un rapport de balance dont la quantité est le nombre de passages imprimé (OPER), sans poids
	 * ni colonne de pièces (`external\Line.quantityPassages`, chantier ticket-balance, lot pièces lues par
	 * OPER). La colonne naît à FALSE : aucune ligne déjà lue ne tirait sa quantité des passages.
	 */
	public static function do279(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'externalLine') === FALSE
			or SchemaLib::hasColumn($structureBase, 'externalLine', 'quantityPassages')
		) {
			return;
		}

		new \ModuleAdministration('external\Line')->rebuild();

	}

	/**
	 * Une opération bancaire décochée à l'import du mois (`bank\Cashflow.declined`, chantier
	 * ecritures-justificatifs, lot 1). La colonne naît à FALSE : aucune ligne n'était décochée avant elle.
	 */
	public static function do278(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'bankCashflow') === FALSE
			or SchemaLib::hasColumn($structureBase, 'bankCashflow', 'declined')
		) {
			return;
		}

		new \ModuleAdministration('bank\Cashflow')->rebuild();

	}

	/**
	 * Les investissements prévus du prévisionnel (chantier prévisionnel, lot 3, bout 6) : un achat de matériel,
	 * son mois et son taux de TVA (`projection\ProjectionInvestment`).
	 *
	 * Une base en création n'a pas encore sa table du journal, que `getWithoutDatabase()` prend pour
	 * témoin : `initializeStart()` y pose les tables du package juste après, et lèverait sur celle que
	 * cette migration aurait créée.
	 */
	public static function do277(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, \securing\Log::model()->getTable()) === FALSE
			or SchemaLib::hasTable($structureBase, 'projectionProjectionInvestment')
		) {
			return;
		}

		new \ModuleAdministration('projection\ProjectionInvestment')->init();

	}

	/**
	 * Le justificatif réglé par un associé (chantier pieces-justificatives, lot Q5) : le membre de la structure
	 * relié à un tiers (`thirdParty\ThirdParty.user`) et la réponse du déposant à « Qui a payé ce
	 * justificatif ? » (`proof\Proof.payer`). Les deux colonnes naissent à NULL : aucun tiers n'était relié,
	 * aucune question n'était posée.
	 */
	public static function do276(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		if(
			SchemaLib::hasTable($structureBase, 'thirdParty')
			and SchemaLib::hasColumn($structureBase, 'thirdParty', 'user') === FALSE
		) {
			new \ModuleAdministration('thirdParty\ThirdParty')->rebuild();
		}

		if(
			SchemaLib::hasTable($structureBase, 'proof')
			and SchemaLib::hasColumn($structureBase, 'proof', 'payer') === FALSE
		) {
			new \ModuleAdministration('proof\Proof')->rebuild();
		}

	}

	/**
	 * L'index des écritures par numéro de compte (`journal\Operation`, `["accountNumber"]`, relevé de performance du
	 * 30/10) : savoir si un compte du plan est utilisé lit tous les numéros distincts des écritures
	 * (`AccountLib::readUsedClasses()`), qui parcourait la table entière.
	 */
	public static function do275(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'journalOperation') === FALSE
			or SchemaLib::hasIndex($structureBase, 'journalOperation', 'journalOperation_index_6')
		) {
			return;
		}

		new \ModuleAdministration('journal\Operation')->rebuild();

	}

	/**
	 * Les acomptes du simplifié agricole annuel dans le prévisionnel (chantier prévisionnel, lot 3, bout 5) :
	 * le montant de chaque acompte saisi par la structure (`projection\Projection.vatDeposit`).
	 */
	public static function do274(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'projection') === FALSE
			or SchemaLib::hasColumn($structureBase, 'projection', 'vatDeposit')
		) {
			return;
		}

		new \ModuleAdministration('projection\Projection')->rebuild();

	}

	/**
	 * Le dépôt des envois sur PassTrans (`edi\Transmission`, chantier partenaire-edi, bout F) :
	 * l'interchange signée telle qu'elle est partie, les dépôts manqués et le passage en échec
	 * (statut `failed`, R-102), et le statut `unanswered` d'un envoi perdu que l'équipe a renvoyé.
	 * Les envois existants n'ont jamais été déposés : ils restent sans interchange, à zéro essai.
	 */
	public static function do273(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'ediTransmission') === FALSE
			or (
				SchemaLib::hasColumn($structureBase, 'ediTransmission', 'interchange')
				and str_contains(SchemaLib::getColumnType($structureBase, 'ediTransmission', 'status'), "'unanswered'")
			)
		) {
			return;
		}

		new \ModuleAdministration('edi\Transmission')->rebuild();

	}

	/**
	 * La TVA en CA3 du prévisionnel (chantier prévisionnel, lot 3, bout 4) : le choix du crédit
	 * (`projection\Projection.vatCredit`) et la ligne de la TVA due au titre d'avant la période
	 * (`projection\ProjectionLine.line`, en fin de liste de l'enum).
	 */
	public static function do272(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'projection') === FALSE
		) {
			return;
		}

		if(SchemaLib::hasColumn($structureBase, 'projection', 'vatCredit') === FALSE) {
			new \ModuleAdministration('projection\Projection')->rebuild();
		}

		if(str_contains(SchemaLib::getColumnType($structureBase, 'projectionProjectionLine', 'line'), "'vat-previous'") === FALSE) {
			new \ModuleAdministration('projection\ProjectionLine')->rebuild();
		}

	}

	/**
	 * Les lignes du libellé et le nom de la contrepartie des opérations Enable Banking déjà importées,
	 * relus dans la réponse de l'API que l'import garde (`bank\Import.raw`). Le nom se lisait sous deux
	 * clés que l'API ne rend pas, et restait vide.
	 *
	 * Elle reprend la conversion des opérations du connecteur bancaire sans l'appeler : la
	 * migration est publiée et le connecteur ne l'est pas. Chaque écriture ne touche qu'une colonne encore
	 * vide, ce qui la rend rejouable et laisse un nom saisi depuis tel quel. Une opération présente dans
	 * plusieurs imports se retrouve par son compte et son `fitid`, que l'index unique sert.
	 */
	public static function do271(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'bankCashflow') === FALSE
			or SchemaLib::hasColumn($structureBase, 'bankCashflow', 'remittance') === FALSE
		) {
			return;
		}

		$database = \structure\Structure::model()->pdo();

		$tableImport = $database->api->field($structureBase).'.'.$database->api->field('bankImport');
		$tableCashflow = $database->api->field($structureBase).'.'.$database->api->field('bankCashflow');

		$imports = $database->select('SELECT id, account FROM '.$tableImport.' WHERE source = \'enable-banking\' AND raw IS NOT NULL AND account IS NOT NULL ORDER BY id')->fetchAll();

		foreach($imports as $import) {

			$transactions = json_decode((string)$database->selectUnique('SELECT raw FROM '.$tableImport.' WHERE id = '.(int)$import['id']), TRUE);

			if(is_array($transactions) === FALSE) {
				continue;
			}

			foreach($transactions as $transaction) {

				$fitid = $transaction['transaction_id'] ?? $transaction['entry_reference'] ?? NULL;

				if(($transaction['status'] ?? NULL) !== 'BOOK' or $fitid === NULL) {
					continue;
				}

				$where = ' WHERE account = '.(int)$import['account'].' AND fitid = '.$database->api->quote((string)$fitid);

				$remittance = $transaction['remittance_information'] ?? [];
				$lines = array_values(array_filter(array_map(trim(...), is_array($remittance) ? $remittance : [$remittance]), fn($line) => $line !== ''));

				if($lines !== []) {
					SchemaLib::exec('UPDATE '.$tableCashflow.' SET remittance = '.$database->api->quote(json_encode($lines, JSON_UNESCAPED_UNICODE)).$where.' AND remittance IS NULL');
				}

				$party = (($transaction['credit_debit_indicator'] ?? NULL) === 'CRDT') ? 'debtor' : 'creditor';
				$name = $transaction[$party]['name'] ?? '';

				if($name !== '') {
					SchemaLib::exec('UPDATE '.$tableCashflow.' SET name = '.$database->api->quote(ucwords(strtolower($name))).$where.' AND (name IS NULL OR name = \'\')');
				}

			}

		}

	}

	/**
	 * Les lignes du libellé d'une opération bancaire telles que la banque les envoie
	 * (`bank\Cashflow.remittance`), que l'écran des opérations découpe en nature, tiers et contexte.
	 */
	public static function do270(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'bankCashflow') === FALSE
			or SchemaLib::hasColumn($structureBase, 'bankCashflow', 'remittance')
		) {
			return;
		}

		new \ModuleAdministration('bank\Cashflow')->rebuild();

	}

	/**
	 * Les lignes de trésorerie du prévisionnel (`projection\ProjectionLine.line`, chantier prévisionnel,
	 * lot 3, bout 3) : le solde d'ouverture, les prélèvements, les apports et les subventions
	 * d'investissement s'ajoutent en fin de liste de l'enum.
	 */
	public static function do269(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'projectionProjectionLine') === FALSE
			or str_contains(SchemaLib::getColumnType($structureBase, 'projectionProjectionLine', 'line'), "'opening-balance'")
		) {
			return;
		}

		new \ModuleAdministration('projection\ProjectionLine')->rebuild();

	}

	/**
	 * Les réglages d'accueil des membres (`dashboard\Preference`) quittent la base commune pour celle de
	 * leur structure (chantier open-source, lot 8-1 ter), comme les notes en `do267`.
	 */
	public static function do268(\structure\Structure $eStructure, string $base, string $structureBase) {

		self::copyFromCommon($eStructure, $base, $structureBase, ['dashboard\Preference' => 'dashboardPreference']);

	}

	/**
	 * Les notes de la structure (`note\Note`, `note\Notebook`, `note\Target`) quittent la base commune pour
	 * la sienne (chantier open-source, lot 8-1), avec leurs identifiants, que les adresses et les
	 * rattachements citent.
	 */
	public static function do267(\structure\Structure $eStructure, string $base, string $structureBase) {

		self::copyFromCommon($eStructure, $base, $structureBase, ['note\Notebook' => 'noteNotebook', 'note\Note' => 'note', 'note\Target' => 'noteTarget']);

	}

	/**
	 * La recopie des lignes d'une structure depuis les tables communes d'un package vers sa base
	 * (chantier open-source, lot 8), `$tables` portant `[module => table]`.
	 *
	 * Elle lit la base commune et écrit la base de la structure dans une même instruction : c'est
	 * l'exception que le lot 8 accorde à la règle qui interdit de joindre les deux bases (décidé le
	 * 2026-10-29). Elle ne lit qu'un tenant, par `WHERE structure`, ou par la condition que `$conditions` donne à une
	 * table sans colonne `structure`, qui la borne par son parent, et ne vaut que dans un `doNN`.
	 *
	 * `CREATE TABLE … LIKE` reprend la table commune telle qu'elle est, colonnes dans le même ordre, d'où
	 * le `SELECT *`. La garde ne tient une base pour migrée que lorsqu'elle porte toutes les tables, d'où
	 * deux précautions pour qu'une table présente porte toujours toutes ses lignes. Une recopie qui lève
	 * retire ses tables. Une recopie arrêtée sans lever, processus tué ou erreur fatale, ne passe par
	 * aucun `catch` : chaque table se remplit donc sous un nom de travail et ne prend son nom qu'une fois
	 * ses lignes comptées, par un `RENAME TABLE` qui est atomique. Une table arrêtée en cours de remplissage
	 * reste absente, et la recopie entière se rejoue à la prochaine ouverture.
	 */
	private static function copyFromCommon(\structure\Structure $eStructure, string $base, string $structureBase, array $tables, array $conditions = []): void {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		// Une base en création n'a pas encore sa table du journal, que `getWithoutDatabase()` prend pour
		// témoin : `initializeStart()` y pose les tables du package juste après, et lèverait sur celles
		// qu'une recopie aurait créées.
		if(SchemaLib::hasTable($structureBase, \securing\Log::model()->getTable()) === FALSE) {
			return;
		}

		if(array_filter($tables, fn(string $table) => SchemaLib::hasTable($structureBase, $table) === FALSE) === []) {
			return;
		}

		// Une base commune d'où les tables sont retirées (pour les notes,
		// `migration/2026-10-29-notes-tables-communes-retirees.md`) n'a plus rien à recopier : une base de
		// structure restée en arrière reçoit ses tables vides.
		if(array_filter($tables, fn(string $table) => SchemaLib::hasTable($base, $table) === FALSE) !== []) {

			foreach($tables as $module => $table) {

				if(SchemaLib::hasTable($structureBase, $table) === FALSE) {
					new \ModuleAdministration($module)->init();
				}

			}

			return;

		}

		$database = \structure\Structure::model()->pdo();

		try {

			foreach($tables as $table) {

				$from = $database->api->field($base).'.'.$database->api->field($table);
				$to = $database->api->field($structureBase).'.'.$database->api->field($table);
				$copy = $database->api->field($structureBase).'.'.$database->api->field(self::getCopyTable($table));

				SchemaLib::exec('DROP TABLE IF EXISTS '.$copy);
				SchemaLib::exec('CREATE TABLE '.$copy.' LIKE '.$from);

				$condition = $conditions[$table] ?? 'structure = '.(int)$eStructure['id'];

				SchemaLib::exec('INSERT INTO '.$copy.' SELECT * FROM '.$from.' WHERE '.$condition);

				$expected = (int)$database->selectUnique('SELECT COUNT(*) FROM '.$from.' WHERE '.$condition);

				if(SchemaLib::countRows($structureBase, self::getCopyTable($table)) !== $expected) {
					throw new \Exception('Copy of structure #'.$eStructure['id'].' is incomplete in '.$table);
				}

				SchemaLib::exec('DROP TABLE IF EXISTS '.$to);
				SchemaLib::exec('RENAME TABLE '.$copy.' TO '.$to);

			}

		} catch(\Throwable $e) {

			foreach($tables as $table) {
				SchemaLib::exec('DROP TABLE IF EXISTS '.$database->api->field($structureBase).'.'.$database->api->field($table));
				SchemaLib::exec('DROP TABLE IF EXISTS '.$database->api->field($structureBase).'.'.$database->api->field(self::getCopyTable($table)));
			}

			throw $e;

		}

	}

	/**
	 * Le nom de travail d'une table que `copyFromCommon()` remplit.
	 */
	private static function getCopyTable(string $table): string {
		return $table.'Copying';
	}

	/**
	 * Le choix des parts égales sur une ligne du prévisionnel (`projection\ProjectionLine.isSplitEqual`,
	 * chantier prévisionnel, lot 3, bout 2), créé à FALSE : le découpage par défaut, celui d'avant lui.
	 */
	public static function do266(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'projectionProjectionLine') === FALSE
			or SchemaLib::hasColumn($structureBase, 'projectionProjectionLine', 'isSplitEqual')
		) {
			return;
		}

		new \ModuleAdministration('projection\ProjectionLine')->rebuild();

	}

	/**
	 * L'index des justificatifs par déposant (`proof\Proof.createdBy`, chantier pieces-justificatives,
	 * lot dépôt des membres) : « Mes justificatifs » ne lit que les dépôts de qui la demande
	 * (`DepositLib::getByDepositor()`, `countByDepositor()`).
	 */
	public static function do265(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasIndex($structureBase, 'proof', 'proof_index_9')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * La part d'une charge partagée avec l'activité annexe (`account\Account`, sa catégorie et
	 * `sharedPartPercent`, chantier multi-activités, bout 10), créée vide : aucune clé de répartition
	 * n'existait avant elle.
	 */
	public static function do264(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'account') === FALSE
			or SchemaLib::hasColumn($structureBase, 'account', 'sharedPartPercent')
		) {
			return;
		}

		new \ModuleAdministration('account\Account')->rebuild();

	}

	/**
	 * L'index des lectures d'emprunt par justificatif (`loan\Reading.proof`, chantier prévisionnel, lot 2,
	 * bout 7c) : la liste et la fiche des justificatifs du dossier Emprunts retrouvent l'emprunt créé depuis
	 * chacun (`ReadingLib::getLoansByProofs()`).
	 */
	public static function do263(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'loanReading') === FALSE
			or SchemaLib::hasIndex($structureBase, 'loanReading', 'loanReading_index_1')
		) {
			return;
		}

		new \ModuleAdministration('loan\Reading')->rebuild();

	}

	/**
	 * Le document d'aucun des quatre formats (`external\Document`, type `OTHER`, chantier ticket-balance, lot
	 * lecture générique), avec ses remarques : la valeur d'enum et la colonne arrivent ensemble. Ses lignes
	 * gardent le produit que la seconde lecture propose (`external\Line`, `productSuggested`).
	 */
	public static function do262(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(SchemaLib::hasDatabase($structureBase) === FALSE) {
			return;
		}

		if(
			SchemaLib::hasTable($structureBase, 'externalDocument') and
			SchemaLib::hasColumn($structureBase, 'externalDocument', 'remarks') === FALSE
		) {
			new \ModuleAdministration('external\Document')->rebuild();
		}

		if(
			SchemaLib::hasTable($structureBase, 'externalLine') and
			SchemaLib::hasColumn($structureBase, 'externalLine', 'productSuggested') === FALSE
		) {
			new \ModuleAdministration('external\Line')->rebuild();
		}

	}

	/**
	 * La colonne du justificatif reçu par e-mail (`proof\Proof`, `email`, chantier pieces-justificatives, lot
	 * e-mail), avec son index : `do260` crée la table qu'elle délègue.
	 */
	public static function do261(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'proof') === FALSE
			or SchemaLib::hasColumn($structureBase, 'proof', 'email')
		) {
			return;
		}

		new \ModuleAdministration('proof\Proof')->rebuild();

	}

	/**
	 * Les e-mails reçus à l'adresse de dépôt des justificatifs (`proof\Email`, chantier pieces-justificatives,
	 * lot e-mail), créés vides : aucun e-mail n'arrivait avant elle.
	 */
	public static function do260(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or $eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE
			or SchemaLib::hasTable($structureBase, 'proofEmail')
		) {
			return;
		}

		new \ModuleAdministration('proof\Email')->init();

	}

	/**
	 * Le refus d'un relevé de carte bancaire (`bank\Import.refusal`, `CARD_STATEMENT`, chantier import-bank-pdf,
	 * lot releve-carte) : la valeur d'enum s'ajoute en fin de liste.
	 */
	public static function do259(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE or
			SchemaLib::hasTable($structureBase, 'bankImport') === FALSE or
			str_contains(SchemaLib::getColumnType($structureBase, 'bankImport', 'refusal'), "'card-statement'")
		) {
			return;
		}

		new \ModuleAdministration('bank\Import')->rebuild();

	}

	/**
	 * L'index des liens entre écritures et opérations bancaires par opération (`journal\OperationCashflow`,
	 * `["cashflow"]`, chantier pieces-justificatives, lot V2, bout 4) : la fiche d'un justificatif lit les
	 * groupes d'écritures de ses opérations bancaires (`ProofLib::fillOperationGroups()`), que l'index d'unicité
	 * `["operation", "cashflow"]` ne sert pas.
	 */
	public static function do258(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'journalOperationCashflow') === FALSE
			or SchemaLib::hasIndex($structureBase, 'journalOperationCashflow', 'journalOperationCashflow_index_0')
		) {
			return;
		}

		new \ModuleAdministration('journal\OperationCashflow')->rebuild();

	}

	/**
	 * L'index des opérations bancaires d'un compte par date (`bank\Cashflow`, `["account", "date"]`, chantier
	 * prévisionnel, lot 2, bout 6b) : l'échéance d'emprunt proposée au rapprochement lit les débits du compte
	 * autour de la date de l'opération (`DueLib::getDebits()`). Le nouvel index prend le rang 1 et repousse celui de
	 * l'empreinte au rang 2 : `bankCashflow_index_1` existe donc déjà, et seul `bankCashflow_index_2` dit que la
	 * table est reconstruite.
	 */
	public static function do257(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'bankCashflow') === FALSE
			or SchemaLib::hasIndex($structureBase, 'bankCashflow', 'bankCashflow_index_2')
		) {
			return;
		}

		new \ModuleAdministration('bank\Cashflow')->rebuild();

	}

	/**
	 * L'index de la banque d'un emprunt (`loan\Loan.thirdParty`, chantier prévisionnel, lot 2, bout 6a) : la
	 * suppression d'un tiers retrouve les emprunts dont il est la banque (`LoanLib::detachThirdParty()`).
	 */
	public static function do256(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'loan') === FALSE
			or SchemaLib::hasIndex($structureBase, 'loan', 'loan_index_2')
		) {
			return;
		}

		new \ModuleAdministration('loan\Loan')->rebuild();

	}

	/**
	 * La commission qu'un magasin de producteurs imprime sur son état de dépôt-vente (`external\Document.commission`,
	 * chantier ticket-balance, lot état de dépôt-vente). La colonne naît à NULL : aucun document lu avant elle n'en
	 * relevait.
	 */
	public static function do255(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'externalDocument') === FALSE
			or SchemaLib::hasColumn($structureBase, 'externalDocument', 'commission')
		) {
			return;
		}

		new \ModuleAdministration('external\Document')->rebuild();

	}

	/**
	 * Le dernier doNN retiré : toute base de production l'avait joué quand les doNN jusqu'à lui ont quitté ce
	 * fichier. Une base restée en deçà n'a plus de quoi se migrer, elle se recharge.
	 */
	const FLOOR = 253;

	/**
	 * Les secondes qu'une ouverture de base (`StructureLib::connectDatabase()`) attend la migration que joue un autre
	 * processus sur la même structure. Sans attente, la requête lirait et écrirait la base à moitié migrée : pendant
	 * une recopie depuis la base commune (`copyFromCommon()`), une écriture se perdrait avec les tables que la recopie
	 * efface sur un compte faux, alors que la page ou l'API aurait répondu un succès. Le verrou est nommé par
	 * structure : seules les requêtes de la structure en cours de migration attendent, et au-delà elles lèvent
	 * `MigrateWaitException` plutôt que de toucher la base.
	 *
	 * N'attendent pas : `one()` et `all()`, pour qu'une attente expirée n'arrête jamais `data/migrate`, qui laisse la
	 * structure à la requête qui la migre ; une ouverture sans migration, dont les parcours de `runByStructures()` et
	 * l'intervention ouverte par qui n'est pas membre (`series/page/task.p.php`) ; une ouverture faite dans une
	 * transaction, où `live()` rend la main avant le verrou.
	 */
	const CONNECT_WAIT = 30;

	private static ?array $running = NULL;

	/**
	 * Les parts d'une ligne de frais dans la valeur des biens de sa facture (`invoicing\LineShare`, chantier
	 * normalisation-comptes-achats, I4), créées vides : aucune ligne ne se répartissait avant elles.
	 */
	public static function do254(\structure\Structure $eStructure, string $base, string $structureBase) {

		if(
			SchemaLib::hasDatabase($structureBase) === FALSE
			or SchemaLib::hasTable($structureBase, 'invoicingLineShare')
		) {
			return;
		}

		new \ModuleAdministration('invoicing\LineShare')->init();

	}

	/**
	 * Migre jusqu'à do<until> les structures en deçà, et rend leur nombre, qu'elles aient une base ou non : une
	 * structure sans base monte en version sans DDL. `$verbose` à FALSE ne laisse aucune ligne par structure, pour un
	 * journal qui n'en garde que le bilan.
	 */
	public static function all(int $until = self::VERSION, bool $verbose = TRUE): int {

		$cStructure = \structure\StructureLib::getForMigrate($until);

		$i = 1;

		foreach($cStructure as $eStructure) {

			self::one($eStructure, $until, $verbose);

			$i++;

			if($verbose and $i % 100 === 0) {
				echo $i."\r";
			}

		}

		return $cStructure->count();

	}

	/**
	 * Rejoue doN et les suivants sur les bases de dev qui les ont déjà passés. `live()` ne compare qu'un
	 * entier : une base de dev qui a joué le doNN d'un arbre partagé avant qu'une collision le renumérote
	 * saute en silence celui qui prend sa place. Le rejeu ne vaut qu'en dev, la production ne voyant que
	 * l'ordre d'origin/main, et il est sans dommage parce que chaque doNN est idempotent
	 * (`MigrationIdempotent`). Une structure donnée borne le rejeu à sa base.
	 */
	public static function replay(int $from, \structure\Structure $eStructure = new \structure\Structure()): void {

		$rewound = self::rewind($from, $eStructure);

		echo $rewound.' structure(s) rewound to version '.(($from - 1) * 10)."\n";

		if($eStructure->notEmpty()) {
			self::one(\structure\StructureLib::getById($eStructure['id']));
		} else {
			self::all();
		}

	}

	/** Ramène sous doN les bases qui l'ont passé, et rend leur nombre. */
	public static function rewind(int $from, \structure\Structure $eStructure = new \structure\Structure()): int {

		if(LIME_ENV !== ENV_DEV) {
			throw new \Exception('Replay rewinds dev databases only');
		}

		if($from <= self::FLOOR or $from > self::VERSION) {
			throw new \Exception('Replay starts between do'.(self::FLOOR + 1).' and do'.self::VERSION);
		}

		return \structure\StructureLib::rewindVersion(($from - 1) * 10, $eStructure);

	}

	public static function one(\structure\Structure $eStructure, int $until = self::VERSION, bool $verbose = TRUE): void {

		// Une ouverture qui migre irait jusqu'à la tête de l'arbre, au-delà de la borne : `live()` migre une seule
		// fois, ici, jusqu'à elle. La ligne de la structure sort après la migration, comme quand l'ouverture migrait.
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		self::live($eStructure, $until);

		if($verbose) {
			echo 'Structure #'.$eStructure['id']."\n";
		}

	}

	/**
	 * Migre la base jusqu'à do<until>, la tête du code par défaut. Une borne en deçà de la tête ne sert qu'à la
	 * dev, qui sert l'arbre de travail et ne doit jouer sur toutes ses bases que les doNN poussés
	 * (`getUpstreamBound()`).
	 *
	 * `$wait` secondes d'attente du verrou d'une migration jouée ailleurs (`CONNECT_WAIT`) ; à zéro, la structure est
	 * laissée à qui la migre.
	 */
	public static function live(\structure\Structure $eStructure, int $until = self::VERSION, int $wait = 0): void {

		// MySQL valide implicitement la transaction ouverte au premier DDL d'une migration : on attend la
		// prochaine connexion hors transaction, ou data/migrate.
		if(\structure\Structure::model()->inTransaction()) {
			return;
		}

		if($eStructure['version'] % 10 === 0 and $eStructure['version'] >= $until * 10) {
			return;
		}

		if(self::lock($eStructure, $wait) === FALSE) {

			if($wait > 0) {
				throw new MigrateWaitException($eStructure, $wait);
			}

			return;

		}

		// Après une attente, la version lue avant le verrou peut être périmée : chaque écriture de version porte celle
		// qu'elle attend (`whereVersion()`), donc une migration finie ailleurs les rend sans effet.
		try {
			self::liveLocked($eStructure, $until);
		} finally {
			self::unlock($eStructure);
		}

	}

	private static function liveLocked(\structure\Structure $eStructure, int $until): void {

		// Un processus tué pendant un doNN (signal, mémoire du système, arrêt du serveur) ne passe ni par le
		// catch ni par la fonction d'arrêt : sa version reste en +5. Le verrou tenu ici dit que plus personne
		// ne joue ce doNN, qui se reprend donc à sa version de départ.
		if($eStructure['version'] % 10 !== 0) {
			$eStructure['version'] -= 5;
			self::restoreVersion($eStructure, $eStructure['version']);
		}

		if($eStructure['version'] < self::FLOOR * 10) {
			self::raiseToFloor($eStructure);
		}

		for($version = $eStructure['version']; $version < $until * 10; $version += 10) {

			$newVersion = $version + 10;

			$method = 'do'.($newVersion / 10);

			if(method_exists('\data\MigrateLib', $method) === FALSE) {
				throw new \Exception('Missing method for version '.$newVersion);
			}

			if(
				\structure\Structure::model()
					->whereId($eStructure)
					->whereVersion($version)
					->update($eStructure, [
						'version' => $version + 5
					]) === 0
			) {
				return;
			}

			self::start($eStructure, $version);

			try {

				self::$method(
					$eStructure,
					\structure\Structure::model()->getDatabase(),
					\structure\StructureSetting::getDatabaseName($eStructure)
				);

			} catch(\Throwable $e) {

				self::stop($eStructure);
				self::restoreVersion($eStructure, $version);

				throw $e;

			}

			self::stop($eStructure);

			\structure\Structure::model()
				->whereId($eStructure)
				->whereVersion($version + 5)
				->update($eStructure, [
					'version' => $newVersion
				]);

		}

	}

	/**
	 * Le verrou d'une migration appartient à la connexion MySQL de son processus et tombe avec elle, quelle
	 * que soit la façon dont le processus s'arrête : c'est ce qui sépare un doNN en cours d'un doNN abandonné,
	 * que la version en +5 ne distingue pas. Il se demande sans attendre, sauf à l'ouverture d'une base
	 * (`CONNECT_WAIT`).
	 */
	private static function lock(\structure\Structure $eStructure, int $wait): bool {

		return \structure\Structure::model()
			->select([
				'locked' => new \Sql('GET_LOCK(\''.self::getLockName($eStructure).'\', '.$wait.')', 'int')
			])
			->whereId($eStructure)
			->get()['locked'] === 1;

	}

	private static function unlock(\structure\Structure $eStructure): void {

		\structure\Structure::model()
			->select([
				'released' => new \Sql('RELEASE_LOCK(\''.self::getLockName($eStructure).'\')', 'int')
			])
			->whereId($eStructure)
			->get();

	}

	// Le nom de la base de la structure distingue aussi deux environnements d'un même serveur.
	public static function getLockName(\structure\Structure $eStructure): string {
		return 'migrate-'.\structure\StructureSetting::getDatabaseName($eStructure);
	}

	/**
	 * Une structure sans base n'a rien à migrer : ses tables naîtront de leur `.yml`, dans l'état où les
	 * doNN retirés les auraient laissées. Une base en deçà du plancher, elle, attendrait des doNN qui
	 * n'existent plus.
	 */
	private static function raiseToFloor(\structure\Structure $eStructure): void {

		if(SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructure))) {
			throw new \Exception('Version '.$eStructure['version'].' of structure #'.$eStructure['id'].' is under the floor '.(self::FLOOR * 10).', whose migrations were removed: reload this database');
		}

		\structure\Structure::model()
			->whereId($eStructure)
			->whereVersion($eStructure['version'])
			->update($eStructure, [
				'version' => self::FLOOR * 10
			]);

		$eStructure['version'] = self::FLOOR * 10;

	}

	/**
	 * Une erreur fatale (classe incomplète, mémoire ou temps d'exécution épuisés) arrête le processus sans
	 * passer par le catch de `live()` : seule une fonction d'arrêt est encore appelée après elle. Elle rend
	 * la version de chaque doNN resté en cours, indexé par structure puisque `runAll()` en migre plusieurs
	 * dans le même processus.
	 */
	private static function start(\structure\Structure $eStructure, int $version): void {

		if(self::$running === NULL) {

			register_shutdown_function(function() {

				foreach(self::$running as ['eStructure' => $eStructure, 'version' => $version]) {
					self::restoreVersion($eStructure, $version);
				}

			});

			self::$running = [];

		}

		self::$running[$eStructure['id']] = [
			'eStructure' => $eStructure,
			'version' => $version
		];

	}

	private static function stop(\structure\Structure $eStructure): void {

		unset(self::$running[$eStructure['id']]);

	}

	/**
	 * Une version laissée en +5 ne migre plus jamais : le doNN interrompu rend la sienne et se rejoue à la
	 * connexion suivante, ce que MigrationIdempotent garantit sans dommage.
	 */
	private static function restoreVersion(\structure\Structure $eStructure, int $version): void {

		\structure\Structure::model()
			->whereId($eStructure)
			->whereVersion($version + 5)
			->update($eStructure, [
				'version' => $version
			]);

	}

	/**
	 * La borne d'une migration de toutes les bases de dev, qui sert l'arbre de travail : les doNN poussés, jamais ceux
	 * qu'une session garde dans l'arbre sans les avoir poussés. Rend `until`, la plus petite des deux VERSION, un arbre
	 * en retard n'ayant pas les méthodes de l'amont, ou `reason`, la raison pour laquelle rien ne se joue.
	 *
	 * Chaque doNN à jouer, de celui qui suit `$from` (la version la plus basse des bases à migrer) à la borne, doit avoir
	 * le même code dans l'arbre et dans l'amont, aux commentaires et aux blancs près : un numéro repris par une autre
	 * session, ou un doNN d'amont réécrit dans l'arbre, jouerait ce que l'amont n'a pas. Le code joué est celui de
	 * l'arbre, et un `ModuleAdministration` reconstruit une table d'après le `.m.php` de l'arbre : un module que
	 * reconstruit un doNN à jouer et dont le `.m.php` diffère de l'amont (`$modules`) poserait des colonnes non
	 * poussées.
	 *
	 * Les modules d'un doNN sont ceux qu'il passe à `new \ModuleAdministration('<module>')` et les clés du tableau qu'il
	 * passe à `copyFromCommon()`, seule méthode du moteur qu'un doNN appelle et qui construit une table. Un module qui
	 * n'est pas écrit en littéral fait renoncer à la nuit (`module-illisible`).
	 *
	 * Ce qui échappe à la lecture : le code d'une méthode privée qu'un doNN appelle, au-delà des modules qu'elle reçoit,
	 * et un Lib de l'application qu'un doNN appelle (`StructureLib::create()`), dont le code et les modules sont ceux de
	 * l'arbre.
	 *
	 * @param list<string> $modules Les modules dont le `.m.php` diffère de l'amont (`getModulesFromPaths()`)
	 * @return array{until: ?int, reason: ?string}
	 */
	public static function getUpstreamBound(string $upstream, string $tree, array $modules, int $from): array {

		$upstreamVersion = self::readVersion($upstream);

		if($upstreamVersion === NULL) {
			return ['until' => NULL, 'reason' => 'amont-illisible'];
		}

		$treeVersion = self::readVersion($tree);

		if($treeVersion === NULL) {
			return ['until' => NULL, 'reason' => 'arbre-illisible'];
		}

		$until = min($upstreamVersion, $treeVersion);

		$migrationsUpstream = self::readMigrations($upstream);
		$migrationsTree = self::readMigrations($tree);

		for($number = max(intdiv($from, 10), self::FLOOR) + 1; $number <= $until; $number++) {

			$method = 'do'.$number;

			if(
				isset($migrationsUpstream[$method]) === FALSE or
				isset($migrationsTree[$method]) === FALSE or
				$migrationsUpstream[$method]['code'] !== $migrationsTree[$method]['code']
			) {
				return ['until' => NULL, 'reason' => 'corps-different '.$method];
			}

			foreach($migrationsTree[$method]['modules'] as $module) {

				if($module === NULL) {
					return ['until' => NULL, 'reason' => 'module-illisible '.$method];
				}

				if(in_array($module, $modules, TRUE)) {
					return ['until' => NULL, 'reason' => 'module-different '.$module];
				}

			}

		}

		return ['until' => $until, 'reason' => NULL];

	}

	/**
	 * Les modules des `.m.php` d'une liste de chemins (`git diff --name-only`), d'après le chemin
	 * `<package>/module/<Module>.m.php`, que suit chaque module du dépôt. Les autres chemins sont ignorés.
	 *
	 * @return list<string>
	 */
	public static function getModulesFromPaths(array $paths): array {

		$modules = [];

		foreach($paths as $path) {

			if(preg_match('#(?:^|/)([a-zA-Z0-9]+)/module/([A-Z][a-zA-Z0-9]*)\.m\.php$#', trim($path), $match) === 1) {
				$modules[] = $match[1].'\\'.$match[2];
			}

		}

		return $modules;

	}

	// Lue aux jetons : une constante citée dans un commentaire ou une chaîne ne compte pas.
	private static function readVersion(string $source): ?int {

		$tokens = array_values(array_filter(
			\PhpToken::tokenize($source),
			fn(\PhpToken $token) => $token->isIgnorable() === FALSE
		));

		foreach($tokens as $index => $token) {

			if(
				$token->is(T_CONST) and
				($tokens[$index + 1] ?? NULL)?->text === 'VERSION' and
				($tokens[$index + 2] ?? NULL)?->text === '=' and
				($tokens[$index + 3] ?? NULL)?->is(T_LNUMBER)
			) {
				return (int)$tokens[$index + 3]->text;
			}

		}

		return NULL;

	}

	/**
	 * Le code de chaque doNN d'une source, sans commentaires ni blancs, et les modules qu'il passe à
	 * `ModuleAdministration` ou à `copyFromCommon()` (NULL pour un module qui n'est pas écrit en littéral).
	 *
	 * @return array<string, array{code: string, modules: list<?string>}>
	 */
	private static function readMigrations(string $source): array {

		$tokens = array_values(array_filter(
			\PhpToken::tokenize($source),
			fn(\PhpToken $token) => $token->isIgnorable() === FALSE
		));

		$migrations = [];
		$count = count($tokens);

		for($index = 0; $index < $count; $index++) {

			if(
				$tokens[$index]->is(T_FUNCTION) === FALSE or
				preg_match('/^do[0-9]+$/', $tokens[$index + 1]->text ?? '') === 0
			) {
				continue;
			}

			$method = $tokens[$index + 1]->text;
			$texts = [];
			$modules = [];
			$depth = 0;

			for($position = $index; $position < $count; $position++) {

				$token = $tokens[$position];
				$texts[] = $token->text;

				if($token->text === '{' or $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
					$depth++;
				} else if($token->text === '}') {

					$depth--;

					if($depth === 0) {
						break;
					}

				}

				if(($tokens[$position + 1] ?? NULL)?->text !== '(') {
					continue;
				}

				if(in_array($token->text, ['ModuleAdministration', '\ModuleAdministration'], TRUE)) {
					$modules[] = (($tokens[$position + 3] ?? NULL)?->text === ')') ? self::readLiteral($tokens[$position + 2] ?? NULL) : NULL;
				} else if($token->text === 'copyFromCommon') {
					array_push($modules, ...self::readCopiedModules($tokens, $position + 1));
				}

			}

			$migrations[$method] = [
				'code' => implode(' ', $texts),
				'modules' => $modules
			];

			$index = $position;

		}

		return $migrations;

	}

	/**
	 * Les modules que `copyFromCommon()` construit, les clés du tableau de son quatrième argument, qu'elle passe à
	 * `ModuleAdministration` d'après le `.m.php` de l'arbre. Une clé qui n'est pas écrite en littéral, ou un quatrième
	 * argument qui n'est pas un tableau écrit sur place, rend NULL.
	 *
	 * @param list<\PhpToken> $tokens
	 * @return list<?string>
	 */
	private static function readCopiedModules(array $tokens, int $open): array {

		$count = count($tokens);

		// Le début du quatrième argument, après trois virgules au premier niveau de l'appel
		$argument = 0;
		$depth = 0;

		for($position = $open; $position < $count and $argument < 3; $position++) {

			$text = $tokens[$position]->text;

			if(in_array($text, ['(', '['], TRUE)) {
				$depth++;
			} else if(in_array($text, [')', ']'], TRUE) and --$depth === 0) {
				return [NULL];
			} else if($text === ',' and $depth === 1) {
				$argument++;
			}

		}

		if(($tokens[$position] ?? NULL)?->text !== '[') {
			return [NULL];
		}

		// Chaque clé suit l'ouverture du tableau ou une virgule à son premier niveau
		$modules = [];
		$depth = 0;
		$isKey = FALSE;

		for(; $position < $count; $position++) {

			$text = $tokens[$position]->text;

			if($isKey and $text !== ']') {
				$modules[] = (($tokens[$position + 1] ?? NULL)?->text === '=>') ? self::readLiteral($tokens[$position]) : NULL;
			}

			$isKey = FALSE;

			if(in_array($text, ['(', '['], TRUE)) {
				$isKey = (++$depth === 1);
			} else if(in_array($text, [')', ']'], TRUE) and --$depth === 0) {
				break;
			} else if($text === ',' and $depth === 1) {
				$isKey = TRUE;
			}

		}

		return $modules;

	}

	/**
	 * La valeur d'une chaîne écrite entre apostrophes, NULL pour toute autre forme (variable, `::class`,
	 * guillemets doubles), qui ne se lit pas sans exécuter le code.
	 */
	private static function readLiteral(?\PhpToken $token): ?string {

		if($token === NULL or $token->is(T_CONSTANT_ENCAPSED_STRING) === FALSE or str_starts_with($token->text, '\'') === FALSE) {
			return NULL;
		}

		return str_replace(['\\\\', '\\\''], ['\\', '\''], substr($token->text, 1, -1));

	}

}

/**
 * Une ouverture de base qui a attendu `MigrateLib::CONNECT_WAIT` secondes la migration qu'un autre processus joue sur
 * la même structure. La requête s'arrête là, sans avoir lu ni écrit une base à moitié migrée.
 */
class MigrateWaitException extends \Exception {

	public function __construct(\structure\Structure $eStructure, int $wait) {

		parent::__construct('Structure #'.$eStructure['id'].' is being migrated by another process, still running after '.$wait.' s', 503);

	}

}
