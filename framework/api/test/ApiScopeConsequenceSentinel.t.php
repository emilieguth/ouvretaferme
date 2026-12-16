<?php
namespace api;

/**
 * Test-sentinelle : la phrase que l'écran de consentement OAuth montre pour un scope
 * (`OauthUi::getConsequence()`) nomme tout ce que ce scope ouvre.
 *
 * Une ressource de l'API prend le domaine de son `scopeName` (`ModuleApi::list()`, `read()` et les
 * `request*()`, `framework/core/Api.php`), sans que rien ne rappelle à celui qui l'expose que la phrase
 * lue par la personne qui autorise une application doit la nommer. La phrase se périme alors en
 * silence, et la personne donne accès à plus que ce qu'elle a lu.
 *
 * `RESOURCES` est l'inventaire des ressources de chaque domaine, avec ce que la phrase en dit. Le code
 * fait foi : une ressource apparue ou passée d'un domaine à l'autre se lit d'abord dans la phrase de
 * son domaine, qu'on complète si elle ne la nomme pas, puis se déclare ici.
 *
 * `SCOPES` est l'inventaire des scopes qu'une clé ou un jeton peut porter (`ApiSetting::PERSONAL_SCOPE_NAMES`,
 * `ApiSetting::OAUTH_SCOPE_NAMES`, et tout scope écrit en toutes lettres dans un `*.a.php`). Un scope neuf
 * échoue tant qu'il n'a ni sa phrase ni sa déclaration.
 *
 * Une ressource qui resserre son domaine par un `scopeUsage` se déclare sous `<domaine>.<usage>`, avec ce
 * qu'en dit la phrase de l'usage : la personne qui autorise un usage ne lit que celle-là.
 *
 * Un ancien nom (`ApiSetting::SCOPE_NAMES_RENAMED`) partage le bras de `getConsequence()` de son nom
 * d'aujourd'hui, et n'a donc rien à déclarer.
 *
 * Lancement : dev/test package=api file=ApiScopeConsequenceSentinel
 */
class ApiScopeConsequenceSentinelTest extends \dev\SentinelTest {

	/**
	 * Chaque scope appartient à un domaine, paire `:read` et `:write` qui a son libellé dans
	 * `OauthUi::getDomainAccesses()`, pour la phrase des domaines non demandés.
	 */
	const SCOPES = [
		'general:read', 'general:write',
		'production:read', 'production:write',
		'commercialisation:read', 'commercialisation:write',
		'accounting:read', 'accounting:write',
		'learning:read', 'learning:write',
		'accounting.entries:read', 'accounting.entries:write',
		'accounting.bank:read', 'accounting.bank:write',
		'accounting.cash:read', 'accounting.cash:write',
		'accounting.invoicing:read',
		'accounting.asset:read', 'accounting.asset:write',
		'accounting.vat:read',
		'accounting.proof:read', 'accounting.proof:write',
		'general.structure:read', 'general.structure:write',
		'general.team:read', 'general.team:write',
		'general.hr:read', 'general.hr:write',
		'general.notes:read', 'general.notes:write',
		'general.webhooks:read', 'general.webhooks:write',
		'production.parcel:read', 'production.parcel:write',
		'production.equipment:read', 'production.equipment:write',
		'production.crops:read', 'production.crops:write',
		'production.tasks:read', 'production.tasks:write',
		'production.library:read', 'production.library:write',
		'production.sequence:read', 'production.sequence:write',
		'production.reference:read',
		'commercialisation.products:read', 'commercialisation.products:write',
		'commercialisation.customers:read', 'commercialisation.customers:write',
		'commercialisation.sales:read', 'commercialisation.sales:write',
		'commercialisation.market:read', 'commercialisation.market:write',
		'commercialisation.shops:read', 'commercialisation.shops:write',
		'learning.course:read', 'learning.course:write',
		'learning.session:read',
	];

	/**
	 * Les usages qui ne se demandent qu'en lecture, avec leur raison : aucune de leurs ressources n'a de
	 * route d'écriture, et un `:write` n'ouvrirait rien tout en disant « lire et modifier ».
	 */
	const READ_ONLY_USAGES = [
		'accounting.invoicing' => 'les factures électroniques, qui arrivent de la plateforme agréée ou partent des ventes, et dont l\'API n\'écrit ni statut ni règlement',
		'accounting.vat' => 'les déclarations de TVA, qui se calculent, se déposent et passent en comptabilité à l\'écran',
		'production.reference' => 'les aides agricoles, le catalogue national des produits phytosanitaires et le référentiel des besoins en fertilisation, référentiels communs à toutes les structures qu\'aucune structure n\'écrit',
		'learning.session' => 'les dates des formations et leurs inscriptions, que l\'API lit seulement : elles se programment, s\'annulent et se remplissent à l\'écran, où vivent les e-mails de chacun de ces gestes',
	];

	const SCOPE_MESSAGE = 'scope neuf : l\'écrire avec son jumeau :read ou :write dans ApiSetting::PERSONAL_SCOPE_NAMES pour un domaine, ou dans ApiSetting::OAUTH_SCOPE_NAMES pour un usage (<domaine>.<usage>), la phrase de chacun dans OauthUi::getConsequence() et le libellé de son domaine dans OauthUi::getDomainAccesses(), puis le déclarer dans SCOPES de framework/api/test/ApiScopeConsequenceSentinel.t.php';

	/**
	 * Les scopes écrits en toutes lettres dans un `*.a.php`, passés à une route à la place de celui de
	 * `scopeName`, par fichier.
	 * @var array<string, string[]>
	 */
	private array $literalScopes = [];

	/**
	 * Les usages relevés sur les `scopeUsage` des ressources, `<domaine>.<usage>` => fichiers.
	 * @var array<string, string[]>
	 */
	private array $usages = [];

	/**
	 * `'<fichier>:<domaine>' => '<ce que la phrase du domaine en dit>'`, ou ce qui la dispense d'être nommée.
	 */
	const RESOURCES = [

		'accounting/account/api/Account_0_1beta.a.php:accounting.entries' => 'le plan comptable',
		'accounting/asset/api/Allocation_0_1beta.a.php:accounting.asset' => 'les immobilisations et les subventions qui les financent',
		'accounting/asset/api/Amortization_0_1beta.a.php:accounting.asset' => 'les immobilisations avec leur plan d\'amortissement',
		'accounting/asset/api/Asset_0_1beta.a.php:accounting.asset' => 'les immobilisations avec leur valeur',
		'accounting/asset/api/Depreciation_0_1beta.a.php:accounting.asset' => 'les immobilisations, leurs dépréciations',
		'accounting/asset/api/Revision_0_1beta.a.php:accounting.asset' => 'les immobilisations, leurs révisions',
		'accounting/bank/api/BankAccount_0_1beta.a.php:accounting.bank' => 'les comptes bancaires avec leur banque et leur solde',
		'accounting/bank/api/Cashflow_0_1beta.a.php:accounting.bank' => 'les comptes bancaires et leurs opérations avec le libellé de la banque, et les annotations de l\'équipe avec le nom de leur auteur',
		'accounting/bank/api/Reconciliation_0_1beta.a.php:accounting.bank' => 'leur rapprochement avec les ventes, les factures et la caisse',
		'accounting/cash/api/Cash_0_1beta.a.php:accounting.cash' => 'les cahiers de caisse et leurs opérations',
		'accounting/cash/api/Register_0_1beta.a.php:accounting.cash' => 'les cahiers de caisse avec leur solde',
		'accounting/financialYear/api/FinancialYear_0_1beta.a.php:accounting.entries' => 'les exercices avec leur régime fiscal et leur forme juridique, le FEC, le grand livre, la balance et les états financiers',
		'accounting/invoicing/api/Event_0_1beta.a.php:accounting.invoicing' => 'l\'historique de leurs statuts sur la plateforme agréée',
		'accounting/invoicing/api/Invoicing_0_1beta.a.php:accounting.invoicing' => 'les factures électroniques reçues et émises',
		'accounting/invoicing/api/Line_0_1beta.a.php:accounting.invoicing' => 'les factures électroniques et leurs lignes',
		'accounting/journal/api/JournalCode_0_1beta.a.php:accounting.entries' => 'les journaux',
		'accounting/journal/api/Operation_0_1beta.a.php:accounting.entries' => 'les écritures',
		'accounting/journal/api/Pattern_0_1beta.a.php:accounting.entries' => 'les trames de saisie',
		'accounting/thirdParty/api/ThirdParty_0_1beta.a.php:accounting.entries' => 'les tiers avec leur nom, leur SIRET, leur numéro de TVA, leur adresse et leur adresse de facturation électronique',
		'accounting/vat/api/Declaration_0_1beta.a.php:accounting.vat' => 'les déclarations de TVA',

		'base/hr/api/Absence_0_1beta.a.php:general.hr' => 'ses absences avec leur motif',
		'base/hr/api/Contract_0_1beta.a.php:general.hr' => 'pour chaque salarié, son contrat',
		'base/hr/api/Presence_0_1beta.a.php:general.hr' => 'ses présences',
		'base/hr/api/Teammate_0_1beta.a.php:general.hr' => 'pour chaque salarié',
		'base/hr/api/WorkingTime_0_1beta.a.php:general.hr' => 'son temps de travail',
		'base/note/api/Note_0_1beta.a.php:general.notes' => 'les notes de la structure, celles réservées aux administrateurs comprises',
		'base/note/api/Notebook_0_1beta.a.php:general.notes' => 'leurs carnets',
		'base/structure/api/Configuration_0_1beta.a.php:general.structure' => 'son régime et son numéro de TVA, ses notes de stock et ses réglages de culture',
		'base/structure/api/Invite_0_1beta.a.php:general.team' => 'les invitations en cours avec l\'adresse de la personne invitée',
		'base/structure/api/Member_0_1beta.a.php:general.team' => 'les membres de l\'équipe',
		'base/structure/api/Production_0_1beta.a.php:general.structure' => 'ses productions déclarées',
		'base/structure/api/Role_0_1beta.a.php:general.team' => 'leurs rôles et ce que chacun permet',
		'base/structure/api/Structure_0_1beta.a.php:general.structure' => 'son identité légale, son adresse postale et électronique, sa présentation',
		'base/structure/api/System_0_1beta.a.php:general.structure' => 'sa position, sa surface et son sol, le nombre de personnes qui y travaillent, la part de chaque circuit dans ses ventes',
		'base/user/api/User_0_1beta.a.php:general.team' => 'les membres de l\'équipe avec leur nom, leur photo et leur adresse électronique',
		'framework/api/api/Webhook_0_1beta.a.php:general.webhooks' => 'les abonnements aux webhooks de la clé',
		'framework/api/api/WebhookDelivery_0_1beta.a.php:general.webhooks' => 'le journal de ses envois, et en écriture renvoyer un message',

		'base/product/api/Category_0_1beta.a.php:commercialisation.products' => 'les catégories',
		'base/product/api/Product_0_1beta.a.php:commercialisation.products' => 'les produits avec leur description, leurs prix aux particuliers et aux professionnels, leurs comptes de vente dans le plan comptable',
		'base/product/api/Stock_0_1beta.a.php:commercialisation.products' => 'leur stock, avec chaque mouvement de stock et son commentaire',
		'base/product/api/Unit_0_1beta.a.php:commercialisation.products' => 'les unités de vente',
		'commercialisation/catalog/api/Catalog_0_1beta.a.php:commercialisation.shops' => 'les catalogues',
		'commercialisation/catalog/api/Offer_0_1beta.a.php:commercialisation.shops' => 'les catalogues et leurs offres',
		'commercialisation/payment/api/Method_0_1beta.a.php:commercialisation.sales' => 'les moyens de paiement',
		'commercialisation/payment/api/Payment_0_1beta.a.php:commercialisation.sales' => 'les paiements avec le cahier de caisse où chacun est passé',
		'commercialisation/selling/api/CompositionItem_0_1beta.a.php:commercialisation.products' => 'la composition des paniers',
		'commercialisation/selling/api/Composition_0_1beta.a.php:commercialisation.products' => 'la composition des paniers',
		'commercialisation/selling/api/Configuration_0_1beta.a.php:commercialisation.sales' => 'les réglages de vente',
		'commercialisation/selling/api/CustomerGroup_0_1beta.a.php:commercialisation.customers' => 'les groupes de clients',
		'commercialisation/selling/api/Customer_0_1beta.a.php:commercialisation.customers' => 'les clients avec leur nom, leur adresse électronique, leur téléphone',
		'commercialisation/selling/api/Grid_0_1beta.a.php:commercialisation.customers' => 'les prix réservés à un client ou à un groupe',
		'commercialisation/selling/api/History_0_1beta.a.php:commercialisation.sales' => 'leur historique, l\'historique d\'une vente porte les références de ses paiements chez Stripe et SumUp',
		'commercialisation/selling/api/Invoice_0_1beta.a.php:commercialisation.sales' => 'les factures avec leurs textes, leurs dates d\'envoi et de relance et leur PDF',
		'commercialisation/selling/api/Item_0_1beta.a.php:commercialisation.sales' => 'les ventes avec leurs articles et le compte de chacun dans le plan comptable',
		'commercialisation/selling/api/MarketDevice_0_1beta.a.php:commercialisation.market' => 'les appareils de caisse qui y ont servi avec leur identifiant',
		'commercialisation/selling/api/MarketSaleItem_0_1beta.a.php:commercialisation.market' => 'les marchés avec leurs ventes, leurs articles',
		'commercialisation/selling/api/MarketSale_0_1beta.a.php:commercialisation.market' => 'les marchés avec leurs ventes, leurs articles et leurs paiements',
		'commercialisation/selling/api/MarketSaleUnsealed_0_1beta.a.php:commercialisation.market' => 'les marchés avec leurs ventes',
		'commercialisation/selling/api/Market_0_1beta.a.php:commercialisation.market' => 'les marchés',
		'commercialisation/selling/api/Sale_0_1beta.a.php:commercialisation.sales' => 'les ventes, leurs commentaires et l\'adresse de livraison du client, les bons de livraison et de commande',
		'commercialisation/selling/api/SharedSale_0_1beta.a.php:commercialisation.shops' => 'sur une boutique collective que la structure tient, les ventes de chaque producteur, et le commentaire de la structure sur chaque vente',
		'commercialisation/shop/api/Date_0_1beta.a.php:commercialisation.shops' => 'leurs dates de vente, les commandes passées à chaque date de vente avec leurs articles et le compte de chacun dans le plan comptable, le commentaire de la structure sur chaque vente',
		'commercialisation/shop/api/Department_0_1beta.a.php:commercialisation.shops' => 'leurs rayons',
		'commercialisation/shop/api/Point_0_1beta.a.php:commercialisation.shops' => 'leurs points de livraison avec leur adresse',
		'commercialisation/shop/api/Range_0_1beta.a.php:commercialisation.shops' => 'les catalogues, et à l\'écriture le catalogue proposé aux prochaines dates d\'une boutique collective',
		'commercialisation/shop/api/Share_0_1beta.a.php:commercialisation.shops' => 'la participation des producteurs aux boutiques collectives avec leur nom',
		'commercialisation/shop/api/Shop_0_1beta.a.php:commercialisation.shops' => 'les boutiques avec leurs réglages, leur adresse électronique, leurs instructions de paiement',

		'accounting/proof/api/Proof_0_1beta.a.php:accounting.proof' => 'les justificatifs, avec leurs fichiers, le dossier où ils sont rangés et ce que la lecture en a relevé ; à l\'écriture, leur dépôt et l\'ajout de pages, sans modification ni suppression',

		'main/learning/api/Block_0_1beta.a.php:learning.course' => 'leurs leçons avec leurs blocs et leurs images',
		'main/learning/api/Chapter_0_1beta.a.php:learning.course' => 'leurs modules ; à l\'écriture, la suppression d\'un module emporte la progression, les commentaires et les réponses au quiz de ses lecteurs',
		'main/learning/api/Course_0_1beta.a.php:learning.course' => 'les formations de la structure avec leur présentation, leur prix et leur offre, et le bilan de chaque formation en ligne, sans le nom de personne ; à l\'écriture, le prix que paieront les prochains inscrits et la suppression de ses dates et leurs inscriptions',
		'main/learning/api/DateEnrollment_0_1beta.a.php:learning.session' => 'les inscriptions à chaque date, avec le nom, l\'adresse électronique, la structure et le statut de chaque stagiaire, l\'état de son inscription et sa présence',
		'main/learning/api/Date_0_1beta.a.php:learning.session' => 'les dates des formations avec leurs séances, leurs lieux, leurs places et leur prix',
		'main/learning/api/Faq_0_1beta.a.php:learning.course' => 'la foire aux questions, brouillons compris, avec le lien de la discussion d\'où vient chaque question ; à l\'écriture, qu\'une fois publiées tout le monde lit sans compte',
		'main/learning/api/Lesson_0_1beta.a.php:learning.course' => 'leurs leçons ; à l\'écriture, la suppression d\'une leçon emporte la progression, les commentaires et les réponses au quiz de ses lecteurs',
		'main/learning/api/Phase_0_1beta.a.php:learning.course' => 'leurs phases',
		'main/learning/api/Question_0_1beta.a.php:learning.course' => 'les questions de leur quiz avec leurs choix ; à l\'écriture, la suppression d\'une question emporte les réponses de ses lecteurs',

		'production/aid/api/Aid_0_1beta.a.php:production.reference' => 'le catalogue des aides agricoles',
		'production/aid/api/Organization_0_1beta.a.php:production.reference' => 'le catalogue des aides agricoles et de leurs organismes',
		'production/map/api/Bed_0_1beta.a.php:production.parcel' => 'le parcellaire, les parcelles et leurs planches',
		'production/map/api/Plot_0_1beta.a.php:production.parcel' => 'le parcellaire, avec le contour et la position des parcelles',
		'production/map/api/Zone_0_1beta.a.php:production.parcel' => 'le parcellaire, avec le contour et la position des zones',
		'production/planning/api/Reminder_0_1beta.a.php:production.tasks' => 'les rappels du planning, et le membre de l\'équipe qui a fait chaque rappel, sans son nom',
		'production/plant/api/Family_0_1beta.a.php:production.library' => 'la bibliothèque d\'espèces et de variétés, avec leurs familles',
		'production/plant/api/Forecast_0_1beta.a.php:production.crops' => 'le prévisionnel par espèce',
		'production/plant/api/PlantGlobal_0_1beta.a.php:production.library' => 'la bibliothèque d\'espèces',
		'production/plant/api/Plant_0_1beta.a.php:production.library' => 'la bibliothèque d\'espèces',
		'production/plant/api/Size_0_1beta.a.php:production.library' => 'la bibliothèque d\'espèces et de variétés, avec leurs calibres',
		'production/plant/api/Tag_0_1beta.a.php:production.library' => 'la bibliothèque d\'espèces et de variétés, avec leurs étiquettes',
		'production/plant/api/VarietyGlobal_0_1beta.a.php:production.library' => 'le référentiel national des variétés',
		'production/plant/api/Variety_0_1beta.a.php:production.library' => 'la bibliothèque de variétés',
		'production/sequence/api/Crop_0_1beta.a.php:production.sequence' => 'les itinéraires techniques, avec leurs cultures',
		'production/sequence/api/Flow_0_1beta.a.php:production.sequence' => 'les itinéraires techniques, avec leurs interventions',
		'production/sequence/api/Sequence_0_1beta.a.php:production.sequence' => 'les itinéraires techniques',
		'production/sequence/api/Slice_0_1beta.a.php:production.sequence' => 'les itinéraires techniques, la répartition de leurs variétés',
		'production/series/api/Comment_0_1beta.a.php:production.tasks' => 'les interventions et leurs commentaires',
		'production/series/api/Cultivation_0_1beta.a.php:production.crops' => 'le planning de culture, avec les séries, leurs cultures et ce qui en a été récolté ; à l\'écriture, la suppression d\'une culture emporte ses interventions, ses récoltes et le temps passé dessus',
		'production/series/api/Harvest_0_1beta.a.php:production.tasks' => 'les interventions, les récoltes',
		'production/series/api/Place_0_1beta.a.php:production.crops' => 'le planning de culture, l\'occupation des planches',
		'production/series/api/Series_0_1beta.a.php:production.crops' => 'le planning de culture, avec les séries',
		'production/series/api/Slice_0_1beta.a.php:production.crops' => 'le planning de culture, la répartition de leurs variétés',
		'production/series/api/Task_0_1beta.a.php:production.tasks' => 'les interventions',
		'production/series/api/Timesheet_0_1beta.a.php:production.tasks' => 'le temps passé par chacun',
		'production/toolbox/api/EquipmentReading_0_1beta.a.php:production.equipment' => 'le carnet d\'entretien du matériel suivi, avec ses relevés de compteur',
		'production/toolbox/api/Equipment_0_1beta.a.php:production.equipment' => 'le carnet d\'entretien du matériel suivi',
		'production/toolbox/api/FertilizationCrop_0_1beta.a.php:production.reference' => 'le référentiel des besoins en fertilisation des cultures',
		'production/toolbox/api/FertilizationMaterial_0_1beta.a.php:production.reference' => 'le référentiel des besoins en fertilisation des matières',
		'production/toolbox/api/FertilizationSource_0_1beta.a.php:production.reference' => 'le référentiel des besoins en fertilisation, avec ses sources',
		'production/toolbox/api/Gauge_0_1beta.a.php:production.parcel' => 'les pluviomètres',
		'production/toolbox/api/MaintenanceDone_0_1beta.a.php:production.equipment' => 'le carnet d\'entretien du matériel suivi, les entretiens faits',
		'production/toolbox/api/Maintenance_0_1beta.a.php:production.equipment' => 'le carnet d\'entretien du matériel suivi, les entretiens prévus',
		'production/toolbox/api/Rain_0_1beta.a.php:production.parcel' => 'les relevés de pluie',
		'production/toolbox/api/WaterMeter_0_1beta.a.php:production.parcel' => 'les compteurs d\'eau',
		'production/toolbox/api/WaterReading_0_1beta.a.php:production.parcel' => 'les compteurs d\'eau et leurs relevés',
		'production/work/api/Action_0_1beta.a.php:production.tasks' => 'les interventions, avec leurs actions',
		'production/work/api/Category_0_1beta.a.php:production.tasks' => 'les interventions, avec leurs catégories',
		'production/work/api/Method_0_1beta.a.php:production.tasks' => 'les interventions, avec leurs méthodes',
		'production/work/api/PhytoProduct_0_1beta.a.php:production.reference' => 'le catalogue national des produits phytosanitaires',
		'production/work/api/PhytoUsage_0_1beta.a.php:production.reference' => 'le catalogue national des produits phytosanitaires et de leurs usages',
		'production/work/api/Supplier_0_1beta.a.php:production.library' => 'les fournisseurs',
		'production/work/api/Tool_0_1beta.a.php:production.equipment' => 'le matériel et les intrants',

	];

	public function init(): void {

		foreach(\dev\SentinelLib::getFiles('.a.php') as $file => $path) {

			$tokens = token_get_all(file_get_contents($path));
			$found = FALSE;

			foreach($tokens as $token) {

				if(is_array($token) === FALSE) {
					continue;
				}

				// Les chaînes du code seulement : un scope cité dans un commentaire n'ouvre aucune route
				if($token[0] === T_CONSTANT_ENCAPSED_STRING and preg_match('/^\'([a-zA-Z.]+:(?:read|write))\'$/', $token[1], $match) === 1) {
					$this->literalScopes[$match[1]][] = $file.':'.$token[2];
				}

			}

			$content = file_get_contents($path);
			$usage = (preg_match('/public\s+string\s+\$scopeUsage\s*=\s*\'([a-zA-Z]+)\'/', $content, $match) === 1) ? $match[1] : NULL;

			foreach(file($path) as $index => $line) {

				if(preg_match('/public\s+string\s+\$scopeName\s*=\s*\'([a-zA-Z]+)\'/', $line, $match) === 1) {

					$domain = ($usage === NULL) ? $match[1] : $match[1].'.'.$usage;

					if($usage !== NULL) {
						$this->usages[$domain][] = $file;
					}

					$this->addFoundKey('resource', $file, $domain, $index + 1);
					$found = TRUE;

				}

			}

			if($found === FALSE) {
				$this->addFoundKey('resource', $file, 'sans scopeName littéral', 1);
			}

		}

	}

	public function testResourceIsNamedByItsScope(): void {

		$this->assertDeclared('resource', self::RESOURCES, 'une ressource de l\'API ouvre un domaine dont la phrase de consentement ne la nomme peut-être pas : relire la phrase du domaine dans OauthUi::getConsequence() et la compléter si besoin, puis déclarer la ressource avec ce que la phrase en dit');

	}

	public function testScopeIsDeclared(): void {

		$found = array_unique(array_merge(ApiSetting::PERSONAL_SCOPE_NAMES, ApiSetting::OAUTH_SCOPE_NAMES, array_keys($this->literalScopes)));

		$new = array_values(array_diff($found, self::SCOPES));
		$this->assertEquals([], $new, self::SCOPE_MESSAGE.' : '.implode(', ', array_map(fn($scope) => $scope.(array_key_exists($scope, $this->literalScopes) ? ' ('.implode(', ', $this->literalScopes[$scope]).')' : ''), $new)));

		$stale = array_values(array_diff(self::SCOPES, $found));
		$this->assertEquals([], $stale, 'scope déclaré dans SCOPES que plus rien ne porte, retirer sa déclaration puis sa phrase de OauthUi::getConsequence() : '.implode(', ', $stale));

		$domains = array_unique(array_map(fn($scope) => strtok($scope, '.:'), self::SCOPES));
		sort($domains);
		$domainsFound = new OauthUi()->getDomains();
		sort($domainsFound);
		$this->assertEquals($domains, $domainsFound, 'les domaines que OauthUi::getDomains() lit dans ApiSetting::PERSONAL_SCOPE_NAMES diffèrent de ceux de SCOPES : un scope sans son jumeau :read ou :write ne forme pas de domaine, et la phrase des domaines non demandés dirait que l\'application n\'a pas accès à celui dont elle reçoit une part');

	}

	/**
	 * Chaque `scopeName` nomme un domaine, et chaque scope a sa phrase et son nom : un scope sans l'un ou
	 * l'autre ferait tomber l'écran de consentement sur le `match` de `OauthUi::getConsequence()` ou de
	 * `OauthUi::getDomainLabel()`, qui n'ont pas de `default` pour que celui qui ajoute un scope écrive ce
	 * qu'il ouvre et comment la personne le reconnaît.
	 */
	public function testDomainHasItsSentences(): void {

		$domains = new OauthUi()->getDomains();
		$declared = array_unique(array_map(fn($key) => strtok(substr($key, strrpos($key, ':') + 1), '.'), array_keys(self::RESOURCES)));

		$this->assertEquals([], array_values(array_diff($declared, $domains)), 'domaine déclaré dans RESOURCES qui n\'est pas une paire :read et :write de ApiSetting::PERSONAL_SCOPE_NAMES, corriger le scopeName de la ressource : '.implode(', ', array_diff($declared, $domains)));
		$this->assertEquals([], array_values(array_diff($domains, $declared)), 'domaine de ApiSetting::PERSONAL_SCOPE_NAMES sans aucune ressource déclarée, retirer le scope ou exposer sa ressource : '.implode(', ', array_diff($domains, $declared)));

		$accesses = array_keys(new OauthUi()->getDomainAccesses());
		$this->assertEquals([], array_values(array_diff($domains, $accesses)), 'domaine de ApiSetting::PERSONAL_SCOPE_NAMES sans libellé dans OauthUi::getDomainAccesses(), que la phrase des domaines non demandés tairait : '.implode(', ', array_diff($domains, $accesses)));
		$this->assertEquals([], array_values(array_diff($accesses, $domains)), 'libellé de OauthUi::getDomainAccesses() pour un domaine qui n\'est pas une paire :read et :write de ApiSetting::PERSONAL_SCOPE_NAMES : '.implode(', ', array_diff($accesses, $domains)));

		foreach(self::SCOPES as $scopeName) {
			$this->assertTrue(new OauthUi()->getConsequence($scopeName, 'Client') !== '', 'scope sans phrase de consentement dans OauthUi::getConsequence() : '.$scopeName);
			$this->assertTrue(new OauthUi()->getDomainLabel(strtok($scopeName, ':'))[0] !== '', 'domaine ou usage sans nom dans OauthUi::getDomainLabel() : '.$scopeName);
		}

	}

	/**
	 * Un usage se demande en lecture et en écriture, comme un domaine : une ressource qui le porte rend ses
	 * routes sous `<domaine>.<usage>:read` et `:write`, qu'un client ne peut demander que s'ils sont dans
	 * `ApiSetting::OAUTH_SCOPE_NAMES`. Un usage de `READ_ONLY_USAGES` n'a que son `:read`, et qu'aucune de ses
	 * routes n'écrive se vérifie sur les routes déclarées (`production/series/test/UsageScopeApi.t.php`).
	 * Et un nom de la liste sans ressource ne donnerait accès à rien.
	 */
	public function testUsageHasItsResources(): void {

		// Les justificatifs et les abonnements aux webhooks, usages de la page des clés, sont dans `PERSONAL_SCOPE_NAMES`
		$names = [...ApiSetting::PERSONAL_SCOPE_NAMES, ...ApiSetting::OAUTH_SCOPE_NAMES];

		foreach($this->usages as $usage => $files) {

			$this->assertTrue(in_array($usage.':read', $names, TRUE), 'usage porté par '.implode(', ', $files).' sans '.$usage.':read dans ApiSetting::OAUTH_SCOPE_NAMES, que ses routes demandent');

			if(array_key_exists($usage, self::READ_ONLY_USAGES)) {
				$this->assertTrue(in_array($usage.':write', $names, TRUE) === FALSE, 'usage déclaré en lecture seule dans READ_ONLY_USAGES qui reçoit '.$usage.':write dans ApiSetting::OAUTH_SCOPE_NAMES : retirer le scope, ou retirer l\'usage de READ_ONLY_USAGES et écrire la phrase de son écriture');
			} else {
				$this->assertTrue(in_array($usage.':write', $names, TRUE), 'usage porté par '.implode(', ', $files).' sans '.$usage.':write dans ApiSetting::OAUTH_SCOPE_NAMES, que ses routes demandent, ou à déclarer dans READ_ONLY_USAGES s\'il n\'a aucune route d\'écriture');
			}

		}

		$this->assertEquals([], array_values(array_diff(array_keys(self::READ_ONLY_USAGES), array_keys($this->usages))), 'usage de READ_ONLY_USAGES qu\'aucune ressource ne porte, retirer sa déclaration : '.implode(', ', array_diff(array_keys(self::READ_ONLY_USAGES), array_keys($this->usages))));

		foreach(ApiSetting::OAUTH_SCOPE_NAMES as $scopeName) {
			$this->assertTrue(array_key_exists(strtok($scopeName, ':'), $this->usages), 'scope de ApiSetting::OAUTH_SCOPE_NAMES qu\'aucune ressource ne porte par son scopeUsage : '.$scopeName);
		}

	}

}
?>
