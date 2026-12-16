<?php
return new class extends \data\UpgradeLib {

	// Les gabarits de page d'un site neuf, tels que les posent les `.md` de ce répertoire (`2026-10-04-website-gabarits-*`),
	// qu'une installation tirée de la copie publique ne reçoit pas, et que la copie de la démonstration écarte avec le
	// package `website`. Un gabarit qui change ensuite le fait par un script à lui, que `data/upgrade` joue après celui-ci.
	private const TEMPLATES = [
		[
			'fqn' => 'homepage',
			'name' => 'Page d\'accueil',
			'description' => 'Modèle pour la page d\'accueil de votre site.',
			'defaultUrl' => '',
			'defaultLabel' => 'Accueil',
			'defaultTitle' => 'Bienvenue sur notre site internet !',
			'defaultDescription' => NULL,
			'defaultContent' => '<main><p>Bienvenue sur notre site internet !</p></main>',
			'autocreate' => TRUE,
			'structureType' => NULL,
			'position' => 1,
		],
		[
			'fqn' => 'news',
			'name' => 'Actualités',
			'description' => 'Modèle pour la page des actualités de votre site.',
			'defaultUrl' => 'actualites',
			'defaultLabel' => 'Actualités',
			'defaultTitle' => 'Nos actualités',
			'defaultDescription' => 'Suivez nos actualités !',
			'defaultContent' => '<main><p>Suivez nos actualités !</p></main>',
			'autocreate' => TRUE,
			'structureType' => NULL,
			'position' => 6,
		],
		[
			'fqn' => 'open',
			'name' => 'Contenu libre',
			'description' => 'Modèle pour créer une page avec le contenu de votre choix.',
			'defaultUrl' => NULL,
			'defaultLabel' => NULL,
			'defaultTitle' => 'Nouvelle page',
			'defaultDescription' => NULL,
			'defaultContent' => NULL,
			'autocreate' => FALSE,
			'structureType' => NULL,
			'position' => NULL,
		],
		[
			'fqn' => 'producers',
			'name' => 'Producteurs',
			'description' => 'Modèle pour la page qui présente les producteurs de votre AMAP.',
			'defaultUrl' => 'nos-producteurs',
			'defaultLabel' => 'Producteurs',
			'defaultTitle' => 'Nos producteurs',
			'defaultDescription' => 'Découvrez les producteurs qui approvisionnent notre AMAP.',
			'defaultContent' => '<main><p>@producers</p></main>',
			'autocreate' => TRUE,
			'structureType' => \reference\WebsiteTemplate::AMAP,
			'position' => 2,
		],
		[
			'fqn' => 'distributions',
			'name' => 'Distributions',
			'description' => 'Modèle pour la page du calendrier des distributions de votre AMAP.',
			'defaultUrl' => 'nos-distributions',
			'defaultLabel' => 'Distributions',
			'defaultTitle' => 'Nos distributions',
			'defaultDescription' => 'Retrouvez les dates et les lieux de nos distributions.',
			'defaultContent' => '<main><p>@distributions</p></main>',
			'autocreate' => TRUE,
			'structureType' => \reference\WebsiteTemplate::AMAP,
			'position' => 3,
		],
		[
			'fqn' => 'membership',
			'name' => 'Adhésion',
			'description' => 'Modèle pour la page d\'adhésion à votre AMAP.',
			'defaultUrl' => 'adherer',
			'defaultLabel' => 'Adhérer',
			'defaultTitle' => 'Adhérer à notre AMAP',
			'defaultDescription' => 'Rejoignez notre AMAP en demandant votre adhésion.',
			'defaultContent' => '<main><p>Vous souhaitez recevoir des paniers de nos producteurs ? Demandez votre adhésion à notre AMAP.</p><p>@membership</p></main>',
			'autocreate' => TRUE,
			'structureType' => \reference\WebsiteTemplate::AMAP,
			'position' => 4,
		],
		[
			'fqn' => 'contact',
			'name' => 'Contact',
			'description' => 'Modèle pour la page de contact de votre AMAP.',
			'defaultUrl' => 'contact',
			'defaultLabel' => 'Contact',
			'defaultTitle' => 'Nous contacter',
			'defaultDescription' => 'Écrivez au bureau de notre AMAP.',
			'defaultContent' => '<main><p>Le bureau de notre AMAP répond à vos questions sur les paniers et les distributions.</p><p>@contactForm</p></main>',
			'autocreate' => TRUE,
			'structureType' => \reference\WebsiteTemplate::AMAP,
			'position' => 5,
		],
	];

	// Le contrôle compte les lignes au lieu de lire le schéma : la table arrive créée et vide avec l'archive de la copie
	// publique, et un contrôle du seul schéma ne sèmerait jamais. Le semis vaut pour une table sans aucun gabarit, celle
	// d'une installation neuve, et non pour une table à qui il en manque un : les gabarits suivent les scripts qui les
	// changent, et un gabarit retiré par l'un d'eux ne revient pas. Le compte ne lit aucune colonne : un script plus
	// récent peut en changer sans gêner celui-ci.
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'referenceWebsiteTemplate') === FALSE or
				\data\SchemaLib::countRows($base, 'referenceWebsiteTemplate') === 0
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// `init()` et `create()` visent la base de leur modèle, toujours la base commune : la redirection les fait
			// porter sur chacune des bases de `getBases()`.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(['reference\\WebsiteTemplate' => $base] + $redirected);

			try {

				if(\data\SchemaLib::hasTable($base, 'referenceWebsiteTemplate') === FALSE) {
					new \ModuleAdministration('reference\\WebsiteTemplate')->init();
				}

				if(\data\SchemaLib::countRows($base, 'referenceWebsiteTemplate') > 0) {
					continue;
				}

				// Les sept ensemble ou aucun : un semis coupé laisserait une table non vide, que le contrôle tiendrait
				// pour semée.
				\reference\WebsiteTemplate::model()->beginTransaction();

					// Sans `build()`, comme tout gabarit : aucun formulaire ne les saisit, ce sont les textes des `.md`,
					// recopiés tels quels.
					foreach(self::TEMPLATES as $template) {
						\reference\WebsiteTemplateLib::create(new \reference\WebsiteTemplate($template));
					}

				\reference\WebsiteTemplate::model()->commit();

			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
