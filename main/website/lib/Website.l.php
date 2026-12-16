<?php
namespace website;

class WebsiteLib extends WebsiteCrud {

	use \Notifiable;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'description'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'description', 'footer'];
	}

	public static function getPropertiesCustomize(): array {
		return ['customDesign', 'customDesignPosition', 'customWidth', 'customText', 'customColor', 'customLinkColor', 'customBackground', 'customFont', 'customTitleFont'];
	}

	// Ce qu'applyDesign() remet aux valeurs par défaut sans l'offre, le thème à part : une référence se relit en base.
	public static function getPropertiesReset(): array {
		return array_diff(self::getPropertiesCustomize(), ['customDesign']);
	}

	// L'apparence enregistrée diffère-t-elle de celle qu'applyDesign() pose sans l'offre ? Sinon, la fin de l'offre ne change rien au site.
	public static function isCustomized(Website $eWebsite): bool {

		if($eWebsite['customDesign']['id'] !== Website::model()->getDefaultValue('customDesign')) {
			return TRUE;
		}

		foreach(self::getPropertiesReset() as $property) {
			if($eWebsite[$property] !== Website::model()->getDefaultValue($property)) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * Le titre que la création propose, depuis le nom de la structure, sans ses contrôles de sens
	 * d'écriture. Un nom plus long que le titre ne se coupe pas au milieu d'un mot : rien n'est
	 * proposé, et la personne écrit le titre qu'elle veut. Un nom qui n'est pas de l'UTF-8 ne
	 * propose rien non plus.
	 */
	public static function getNameProposed(\structure\Structure $eStructure): ?string {

		$eStructure->expects(['name']);

		$name = \structure\StructureLib::removeDirectionControls($eStructure['name']);

		return ($name !== NULL and mb_strlen($name) <= Website::model()->getPropertyRange('name')[1]) ? $name : NULL;

	}

	public static function applyDesign(Website $eWebsite): void {

		if(\structure\StructureLib::getById($eWebsite['structure'])->acceptFeature(\structure\Structure::FEATURE_DESIGN)) {
			return;
		}

		foreach(self::getPropertiesReset() as $property) {
			$eWebsite[$property] = Website::model()->getDefaultValue($property);
		}

		if($eWebsite['customDesign']['id'] !== Website::model()->getDefaultValue('customDesign')) {
			$eWebsite['customDesign'] = \reference\WebsiteDesignLib::getById(Website::model()->getDefaultValue('customDesign'));
		}

	}

	public static function getSitemap(Website $eWebsite): string {

		$cWebpage = WebpageLib::getByWebsite($eWebsite, onlyActive: TRUE, onlyPublic: TRUE);

		$sitemapArray = [];

		foreach($cWebpage as $eWebpage) {

			$sitemapArray[] = [
				'loc' => WebsiteUi::url($eWebsite['eWebsiteDomain'], '/'.$eWebpage['url']),
				'lastmod' => NULL,
				'changefreq' => 'weekly',
				'priority' => '1'
			];

		}

		return \main\SitemapLib::generateSitemap($sitemapArray);

	}

	public static function getByStructure(\structure\Structure $eStructure): Website {

		self::connectStructure($eStructure);

		return Website::model()
			->select(Website::getSelection())
			->whereStructure($eStructure)
			->get();

	}

	/**
	 * L'entrée dans les sites, pour qui n'a pas à savoir qu'ils vivent dans la base de la structure. Chacun tient la
	 * structure dans la sélection de son besoin, et la connexion lit sa version pour la migrer.
	 */
	private static function connectStructure(\structure\Structure $eStructure): void {

		if(\structure\Structure::isConnected($eStructure) === FALSE) {
			\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($eStructure['id']));
		}

	}

	public static function create(Website $e): void {

		$e->expects(['structure', 'eWebsiteDomain' => ['internalDomain']]);

		$e->add([
			'description' => NULL
		]);

		$eWebsiteDomain = $e['eWebsiteDomain'];
		$eWebsiteDomain['structure'] = $e['structure'];

		$eWebsiteDomain->add([
			'domain' => NULL,
			'domainStatus' => NULL,
			'domainTry' => 0,
			'status' => \reference\WebsiteDomain::ACTIVE
		]);

		self::connectStructure($e['structure']);

		Website::model()->beginTransaction();

		try {

			\reference\WebsiteDomainLib::create($eWebsiteDomain);

			// L'annuaire numérote les sites, parce que ce numéro nomme le fichier nginx du domaine et doit rester
			// unique sur tout le parc, ce qu'une numérotation propre à chaque structure ne garantirait pas.
			$e['id'] = $eWebsiteDomain['id'];

			Website::model()->insert($e);

			\structure\FeatureLib::updateFeature($e['structure'], 'hasWebsite', TRUE);

			$cWebsiteTemplate = \reference\WebsiteTemplateLib::getAutocreate($e['structure']);

			foreach($cWebsiteTemplate as $eWebsiteTemplate) {

				$online = self::isAutocreateOnline($e, $eWebsiteTemplate);

				$eWebpage = new Webpage([
					'website' => $e,
					'structure' => $e['structure'],
					'template' => $eWebsiteTemplate,
					'url' => $eWebsiteTemplate['defaultUrl'],
					'title' => $eWebsiteTemplate['defaultTitle'],
					'description' => $eWebsiteTemplate['defaultDescription'],
					'content' => self::getAutocreateContent($e, $eWebsiteTemplate),
					'status' => $online ? Webpage::ACTIVE : Webpage::INACTIVE
				]);

				Webpage::model()->insert($eWebpage);

				$eMenu = new Menu([
					'website' => $e,
					'structure' => $e['structure'],
					'webpage' => $eWebpage,
					'label' => $eWebsiteTemplate['defaultLabel'],
					'status' => $online ? Menu::ACTIVE : Menu::INACTIVE
				]);

				Menu::model()->insert($eMenu);

			}

			self::notify('internalDomainCreated', $eWebsiteDomain);

			Website::model()->commit();

		} catch(\DuplicateException $exception) {

			Website::model()->rollBack();

			self::failDuplicate($exception);

		}

	}

	/**
	 * L'adresse et le domaine sont uniques dans l'annuaire, le seul endroit d'où tout le parc se voit.
	 */
	private static function failDuplicate(\DuplicateException $exception): void {

		switch($exception->getInfo()['duplicate']) {

			case ['structure'] :
				Website::fail('structure.duplicate');
				break;

			case ['internalDomain'] :
				\reference\WebsiteDomain::fail('internalDomain.duplicate');
				break;

			case ['domain'] :
				\reference\WebsiteDomain::fail('domain.duplicate');
				break;

		}

	}

	/**
	 * Le site d'une AMAP prend comme accueil la description saisie à sa création. Celui d'un
	 * producteur garde l'accueil commun du gabarit, comme avant que la description y entre. Sans
	 * description, l'accueil commun reste aussi pour une AMAP.
	 */
	protected static function getAutocreateContent(Website $e, \reference\WebsiteTemplate $eWebsiteTemplate): ?string {

		if(
			$e['structure']->isAmap() and
			$eWebsiteTemplate['fqn'] === 'homepage' and
			$e['description'] !== NULL
		) {
			return '<main><p>'.encode($e['description']).'</p></main>';
		}

		return $eWebsiteTemplate['defaultContent'];

	}

	protected static function isAutocreateOnline(Website $e, \reference\WebsiteTemplate $eWebsiteTemplate): bool {

		return (
			$eWebsiteTemplate['defaultContent'] === NULL or
			str_contains($eWebsiteTemplate['defaultContent'], '@membership') === FALSE or
			WidgetLib::hasMembership($e)
		);

	}

	/**
	 * Le domaine du site d'une structure qui s'arrête : à sa fermeture, ou à la fin d'une AMAP fermée
	 * (`amap\CloseLib::finish()`). Le site reste sur son adresse de Ouvretaferme.
	 */
	public static function deleteDomainByStructure(\structure\Structure $eStructure): void {

		$eWebsite = self::getByStructure($eStructure);

		if($eWebsite->notEmpty() and $eWebsite['eWebsiteDomain']['domain'] !== NULL) {

			$eWebsite['eWebsiteDomain']['domain'] = NULL;

			self::update($eWebsite, ['domain']);

		}

	}

	/**
	 * Les propriétés de l'annuaire se lisent sur `$e['eWebsiteDomain']`, les autres sur le site.
	 */
	public static function update(Website $e, array $properties): void {

		$e->expects(['structure']);

		self::connectStructure($e['structure']);

		$propertiesDomain = array_intersect($properties, ['internalDomain', 'domain', 'domainStatus', 'domainTry', 'status']);

		if($propertiesDomain === []) {
			parent::update($e, $properties);
			return;
		}

		$propertiesWebsite = array_diff($properties, $propertiesDomain);

		$e->expects(['eWebsiteDomain']);

		$eWebsiteDomain = $e['eWebsiteDomain'];

		if(in_array('domain', $propertiesDomain)) {

			// Le domaine a changé
			if($eWebsiteDomain['domain'] !== NULL) {

				if(
					\reference\WebsiteDomain::model()
						->whereStructure($e['structure'])
						->whereDomain($eWebsiteDomain['domain'])
						->exists() === FALSE
				) {
					$propertiesDomain[] = 'domainStatus';
					$propertiesDomain[] = 'domainTry';
					$eWebsiteDomain['domainStatus'] = \reference\WebsiteDomain::PENDING;
					$eWebsiteDomain['domainTry'] = 0;
				}

			} else {
				$propertiesDomain[] = 'domainStatus';
				$eWebsiteDomain['domainStatus'] = NULL;
			}

		}

		if(in_array('internalDomain', $propertiesDomain)) {
			$eWebsiteDomain->expects(['oldInternalDomain']);
		}

		Website::model()->beginTransaction();

		try {

			if($propertiesWebsite !== []) {
				parent::update($e, $propertiesWebsite);
			}

			\reference\WebsiteDomainLib::update($eWebsiteDomain, $propertiesDomain);

			if(
				in_array('internalDomain', $propertiesDomain) and
				$eWebsiteDomain['internalDomain'] !== $eWebsiteDomain['oldInternalDomain']
			) {
				self::notify('internalDomainChanged', $eWebsiteDomain);
			}

			Website::model()->commit();

		} catch(\DuplicateException $exception) {

			Website::model()->rollBack();

			self::failDuplicate($exception);

		}

	}

	/**
	 * Un nom qu'une autre application du site garde pour une autre structure, que la création ou le renommage
	 * d'un site ne doit pas prendre. Sans observateur, aucun nom n'est gardé.
	 */
	public static function isInternalDomainReserved(string $internalDomain, \structure\Structure $eStructure): bool {

		return in_array(TRUE, self::notify('isInternalDomainReserved', $internalDomain, $eStructure), TRUE);

	}

	/**
	 * Un site lisible peut-il être servi sous l'hôte qui a reçu la requête ? Un autre hôte que celui des sites peut le
	 * servir à ses propres conditions, que son observateur pose.
	 */
	public static function acceptHost(\reference\WebsiteDomain $eWebsiteDomain): bool {

		if(\structure\StructureSetting::hasCommercialisationApp()) {
			return (in_array(FALSE, self::notify('acceptHost', $eWebsiteDomain), TRUE) === FALSE);
		} else {
			return TRUE;
		}

	}

	/**
	 * L'entrée publique d'un site se juge sur l'annuaire, avant d'ouvrir la base de sa structure : ouvrir une base la
	 * migre, ce qu'une adresse inconnue ou un site fermé ne doit pas déclencher.
	 */
	public static function acceptPublic(\reference\WebsiteDomain $eWebsiteDomain): bool {

		$eWebsiteDomain->expects(['structure', 'status', 'internalDomain']);

		return (
			($eWebsiteDomain['status'] === \reference\WebsiteDomain::ACTIVE or $eWebsiteDomain['structure']->canCommunication()) and
			self::acceptHost($eWebsiteDomain)
		);

	}

	public static function delete(Website $e): void {

		$e->expects(['id', 'structure', 'eWebsiteDomain']);

		self::connectStructure($e['structure']);

		Website::model()->beginTransaction();

		Menu::model()
			->whereWebsite($e)
			->delete();

		Webpage::model()
			->whereWebsite($e)
			->delete();

		News::model()
			->whereWebsite($e)
			->delete();

		Website::model()->delete($e);

		\reference\WebsiteDomainLib::delete($e['eWebsiteDomain']);

		// Après la suppression et dans sa transaction : l'application qui garde le nom le vérifie comme tout autre,
		// et un site encore en base le lui refuserait.
		self::notify('internalDomainDeleted', $e['eWebsiteDomain']);

		// Une structure n'a qu'un site : sans lui, elle redevient une structure qui n'en a jamais fait, et le
		// tableau de bord le lui propose de nouveau.
		\structure\FeatureLib::updateFeature($e['structure'], 'hasWebsite', FALSE);

		Website::model()->commit();

	}

}
?>
