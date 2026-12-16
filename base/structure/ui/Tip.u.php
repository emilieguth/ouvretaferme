<?php
namespace structure;

class TipUi {

	/**
	 * Une astuce qui présente une fonctionnalité se pose en affiche ; une aide posée sur un écran
	 * déjà rempli, en util-block-info, que le design system réserve à ce cas. L'identifiant porte le nom
	 * de l'astuce : un panneau ouvert sur une page qui a déjà la sienne en montre deux, et « Masquer »
	 * retire celle qu'on a cliquée. Posée seule sur un écran vide, elle ne se masque pas : l'écran n'aurait plus rien.
	 * `$action` porte le geste qu'un package fermé ajoute à son astuce, dont ce package publié ne connaît pas l'adresse.
	 */
	public function getTip(Structure $eStructure, string $tip, bool $closable = TRUE, string $action = ''): string {

		$content = $this->getContent($eStructure, $tip);

		$buttons = $action.$content['buttons'];
		$buttons .= $this->getHelp($tip) ?? '';

		if($closable) {
			$buttons .= '<a data-ajax="/structure/tip:close?id='.$tip.'" data-ajax-method="get" class="btn btn-outline-primary">'.\Asset::icon('x-lg').' '.s("Masquer").'</a>';
		}

		if($content['info']) {

			$h = '<div id="tip-'.$tip.'" class="util-block-info">';
				$h .= '<h4>'.$content['title'].'</h4>';
				$h .= $content['content'];
				$h .= '<div class="flex-buttons">'.$buttons.'</div>';
			$h .= '</div>';

		} else {

			$h = '<div id="tip-'.$tip.'" class="util-start-wrapper">';
				$h .= \main\DesignUi::getStartPoster(
					title: $content['title'],
					word: $content['word'],
					content: $content['content'],
					buttons: $buttons,
					// Le perce-oreille signe les astuces de production, le prévisionnel financier a son histogramme et sa pousse,
					// l'ampoule les outils que la communauté construit, le panneau les astuces de vente et de gestion.
					friend: match($tip) {
						'sequence-weeks' => 'perce-oreille',
						'series-forecast-help' => 'previsionnel',
						'build-beta' => 'ampoule',
						default => 'panneau'
					},
					// Une astuce qui présente un écran changé le montre : sa capture prend la place de l'ami.
					art: $content['art']
				);
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Le bouton qui mène à l'aide ou à la ressource de l'astuce, par `/structure/tip:click`, qui compte le
	 * clic puis redirige vers `TipLib::getLink()`. Une astuce a ce bouton si et seulement si elle a ce
	 * lien : `TipSentinel` compare les deux.
	 */
	public function getHelp(string $tip): ?string {

		$url = '/structure/tip:click?id='.$tip;

		// Les photos sont le geste de leur astuce, les aides en accompagnent un autre.
		return match($tip) {
			'selling-photo' => '<a href="'.$url.'" data-ajax-navigation="never" target="_blank" class="btn btn-primary">'.s("Voir les photos").'</a>',
			'selling-market-start', 'selling-wallet', 'accounting-pre-accounting-fec', 'accounting-pre-accounting-summary', 'accounting-cashflow-attach', 'accounting-operation-attach' => \learning\HelpUi::getButton($url, blank: TRUE),
			default => NULL
		};

	}

	// L'exercice n'est posé sur la structure que par l'observateur de la comptabilité, qui n'est pas
	// publié : la version publique rend l'aide sans lui.
	private function isCashReceipts(Structure $eStructure): bool {

		return ($eStructure['eFinancialYear'] ?? NULL)?->isCashReceipts() === TRUE;

	}

	private function getContent(Structure $eStructure, string $fqn): array {

		$default = [
			'word' => '',
			'buttons' => '',
			'info' => FALSE,
			'art' => '',
		];

		switch($fqn) {

			case 'build-beta' :

				$accent = ['accent' => '<strong class="util-start-word">'];

				$h = '<p>'.s("Cet espace s'adresse à ceux qui développent un outil spécifique à un besoin, en lien avec {siteName}.").'</p>';
				$h .= '<ul>';
					$h .= '<li>'.s("<accent>Partagez vos applications</accent> pour qu'elles aident d'autres producteur·ice·s", $accent).'</li>';
					$h .= '<li>'.s("<accent>Découvrez les applications</accent> développées par d'autres membres de {siteName}", $accent).'</li>';
					$h .= '<li>'.s("<accent>Consultez les ressources</accent> pour vous aider à concrétiser vos idées d'applications", $accent).'</li>';
				$h .= '</ul>';
				$h .= '<p>'.s("<name>Construire</name> est en bêta. Cet espace va évoluer dans les semaines et mois à venir.", ['name' => '<i>']).'</p>';

				return [
					'title' => s("Bienvenue dans Construire"),
					'word' => s("Construire"),
					'content' => $h,
				] + $default;

			case 'build-contribute' :

				$accent = ['accent' => '<strong class="util-start-word">'];

				$h = '<p>'.s("Cet espace s'adresse à celles et ceux qui souhaitent contribuer directement à l'amélioration de {siteName}.").'</p>';
				$h .= '<ul>';
					$h .= '<li>'.s("<accent>Installez {siteName}</accent> sur votre ordinateur et développez vos améliorations", $accent).'</li>';
					$h .= '<li>'.s("<accent>Proposez vos améliorations</accent> à l'équipe de {siteName}", $accent).'</li>';
					$h .= '<li>'.s("<accent>Rendez vos contributions disponibles</accent> aux autres utilisateur·ice·s de {siteName}", $accent).'</li>';
				$h .= '</ul>';
				$h .= '<p>'.s("<name>Construire</name> est en bêta. Cet espace va évoluer dans les semaines et mois à venir.", ['name' => '<i>']).'</p>';

				return [
					'title' => s("Bienvenue dans les améliorations de {siteName}"),
					'word' => s("améliorations"),
					'content' => $h,
				] + $default;

			case 'selling-photo' :

				return [
					'title' => s("Des photos libres de droit pour vos produits"),
					'word' => s("photos libres de droit"),
					'content' => '<p>'.s("Illustrez vos produits avec les photos des principaux légumes que nous mettons à votre disposition.").'</p>',
				] + $default;

			case 'selling-market-start' :

				return [
					'title' => s("La caisse enregistreuse"),
					'word' => s("caisse enregistreuse"),
					'content' => '<p>'.s("Enregistrez les ventes de vos marchés sur une tablette ou un téléphone, à plusieurs vendeurs en même temps. La caisse respecte les obligations d'inaltérabilité, de sécurisation, de conservation et d'archivage des données, et alimente votre comptabilité si vous la tenez sur {siteName}.").'</p>',
				] + $default;

			case 'selling-purchase' :

				$h = '<p>'.s("Notez les produits que vous achetez pour les revendre. Ils viennent en déduction des ventes dans les analyses, et les exports CSV les distinguent.").'</p>';
				$h .= '<p>'.s("Ils n'entrent pas dans votre comptabilité, où ce sont les factures de vos fournisseurs qui comptent.").'</p>';

				return [
					'title' => s("Les achats"),
					'word' => s("achats"),
					'content' => $h,
				] + $default;

			case 'selling-catalog-start' :

				return [
					'title' => s("Les catalogues de produits"),
					'word' => s("catalogues de produits"),
					'content' => '<p>'.s("Tenez vos disponibilités à un seul endroit, et partagez la même gamme et les mêmes stocks entre plusieurs boutiques. Chaque produit d'un catalogue a son stock, sa mise en avant et ses restrictions de commande.").'</p>',
				] + $default;

			case 'selling-wallet' :

				$h = '<p>'.s("Enregistrez les avances de vos clients particuliers, qu'ils dépensent ensuite dans vos boutiques. Chaque cagnotte s'active client par client, garde l'historique de ses opérations et s'intègre à votre comptabilité si vous la tenez sur {siteName}.").'</p>';

				// Sans cagnotte ouverte, l'affiche tient lieu d'écran : son geste est d'en ouvrir une.
				if($eStructure->conf(Feature::class)['hasWallet'] === FALSE) {
					$h .= '<p>'.s("Si vous souhaitez tester la fonctionnalité avant de la déployer, nous vous suggérons de créer une ferme de test ou <demo>d'utiliser la démo</demo> (<link>lire les bonnes pratiques pour tester {siteName}</link>).", ['demo' => '<a href="'.Structure::DEMO_URL.'/cagnottes">', 'link' => \learning\HelpUi::getLinkOpening(\learning\HelpUi::url('obtenir-aide'))]).'</p>';
					$buttons = '<a href="/payment/wallet:enable?structure='.$eStructure['id'].'" class="btn btn-primary">'.s("Activer la cagnotte pour un client").'</a>';
				} else {
					$buttons = '<a href="/selling/configuration:updateWallet?id='.$eStructure['id'].'" class="btn btn-primary">'.s("Paramétrer les cagnottes").'</a>';
				}

				return [
					'title' => s("Les cagnottes"),
					'word' => s("cagnottes"),
					'content' => $h,
					'buttons' => $buttons,
				] + $default;

			case 'sequence-weeks' :

				return [
					'title' => s("Un seul itinéraire technique par espèce"),
					'word' => s("itinéraire technique"),
					'content' => '<p>'.s("Une série créée depuis cet itinéraire peut démarrer une autre semaine : toutes ses interventions se décalent d'autant. Un seul itinéraire de radis suffit pour des séries semées à des semaines différentes.").'</p>',
				] + $default;

			case 'mailing-campaign-help' :

				$h = '<p>'.($eStructure->isAmap() ?
					s("Envoyez un e-mail groupé à une partie de vos contacts, aux adhérents d'un contrat pour les prévenir d'un changement à la prochaine distribution par exemple.") :
					s("Envoyez un e-mail groupé à une partie de vos contacts, aux clients d'une boutique pour annoncer la prochaine vente par exemple.")
				).'</p>';
				$h .= '<p>'.s("Les contacts pour qui vous avez désactivé l'envoi et ceux qui ont refusé vos communications n'en reçoivent pas.").'</p>';
				$h .= '<p>'.s("Un envoi non sollicité, ou un désabonnement refusé, engage votre responsabilité et vous expose à un bannissement à vie de {siteName}.").'</p>';

				return [
					'title' => s("Les campagnes d'e-mailing"),
					'word' => s("campagnes d'e-mailing"),
					'content' => $h,
				] + $default;

			case 'series-forecast-help' :

				$h = '<p>'.s("Le prévisionnel financier met face à face ce que vous comptez vendre et ce que votre production peut donner.").'</p>';
				$h .= '<p>'.s("Saisissez pour chaque espèce votre objectif de vente, votre prix et la part que vous vendez aux particuliers et aux professionnels. Nous en tirons le chiffre d'affaires que vous visez, à comparer avec ce que votre plan de culture peut produire.").'</p>';

				return [
					'title' => s("Le prévisionnel financier"),
					'word' => s("prévisionnel financier"),
					'content' => $h,
				] + $default;

			case 'series-plan-news' :

				// Les passages clés de la liste et de la phrase qui la suit reprennent la couleur du mot du titre.
				$accent = ['accent' => '<strong class="util-start-word">'];

				$h = '<p>'.s("Vous pouvez maintenant :").'</p>';
				$h .= '<ul>';
					$h .= '<li>'.s("<accent>Personnaliser l'affichage</accent> de votre plan de culture en choisissant les informations qui vous importent", $accent).'</li>';
					$h .= '<li>'.s("Afficher sur une saison donnée <accent>les séries de la saison précédente</accent> pour avoir une meilleure vue d'ensemble", $accent).'</li>';
					$h .= '<li>'.s("Modifier <accent>une série ET ses cultures en un clic</accent>", $accent).'</li>';
					$h .= '<li>'.s("Créer vos séries grâce à <accent>l'assistant qui vous suggère les dates</accent> de semis, plantation et récolte en fonction de ce que font vos collègues", $accent).'</li>';
				$h .= '</ul>';
				$h .= '<p>'.s("Avec ces changements, vous avez une <accent>liberté totale</accent> pour paramétrer votre plan de culture en fonction de vos besoins, et vous n'avez (presque) <accent>plus besoin de consulter la fiche de chaque série</accent> !", $accent).'</p>';

				return [
					'title' => s("Ce qui change dans le plan de culture"),
					'word' => s("plan de culture"),
					'content' => $h,
					'art' => \Asset::image('main', 'screenshot/series-plan.jpg', ['class' => 'util-start-screenshot', 'alt' => '', 'loading' => 'lazy']),
				] + $default;

			case 'accounting-invoice-cashflow' :

				return [
					'title' => s("Rapprochez factures et opérations bancaires"),
					'content' => '<p>'.s("{siteName} vous propose de rapprocher vos factures de vos opérations bancaires. Un rapprochement validé marque la facture payée, avec son mode et sa date de paiement.").'</p>',
					'info' => TRUE,
				] + $default;

			case 'accounting-pre-accounting-fec' :

				return [
					'title' => s("La précomptabilité"),
					'word' => s("précomptabilité"),
					'content' => '<p>'.s("Préparez vos ventes, factures et opérations de caisse pour une comptabilité au Plan Comptable Agricole, jusqu'au fichier FEC à importer dans votre logiciel comptable.").'</p>',
				] + $default;

			case 'accounting-pre-accounting-summary' :

				if($this->isCashReceipts($eStructure)) {
					return [
						'title' => s("L'import dans votre livre"),
						'word' => s("import"),
						'content' => '<p>'.s("{siteName} reporte pour vous dans votre livre vos factures émises et reçues, vos ventes et vos opérations de caisse. Une fois vos numéros de compte paramétrés, l'import se fait en un clic chaque mois.").'</p>',
					] + $default;
				}

				return [
					'title' => s("L'import en comptabilité"),
					'word' => s("import"),
					'content' => '<p>'.s("{siteName} écrit pour vous dans le livre journal les écritures de vos factures émises et reçues, de vos ventes et de vos opérations de caisse. Une fois vos numéros de compte paramétrés, l'import se fait en un clic chaque mois.").'</p>',
				] + $default;

			case 'accounting-custom-account' :

				return [
					'title' => s("Personnalisez votre plan comptable"),
					'content' => '<p>'.s("Créez vos propres numéros de compte, un compte courant par associé par exemple, et choisissez le journal par défaut de chaque compte. Tous ceux qui saisissent la comptabilité suivent alors les mêmes règles.").'</p>',
					'info' => TRUE,
				] + $default;

			case 'accounting-cashflow-attach' :

				return [
					'title' => s("Rattacher à des écritures déjà saisies"),
					'content' => '<p>'.s("Les écritures proposées n'ont pas encore de contrepartie en compte {value}. Le rattachement crée seulement cette contrepartie, du montant de l'opération.", '<b>'.\account\AccountSetting::BANK_ACCOUNT_CLASS.'</b>').'</p>',
					'info' => TRUE,
				] + $default;

			case 'accounting-operation-attach' :

				return [
					'title' => s("Rattacher à plusieurs opérations bancaires"),
					'content' => '<p>'.s("Une écriture peut se rattacher à plusieurs opérations, des frais du mois réglés en plusieurs prélèvements par exemple. Chaque opération choisie reçoit sa contrepartie en compte {value}.", '<b>'.\account\AccountSetting::BANK_ACCOUNT_CLASS.'</b>').'</p>',
					'info' => TRUE,
				] + $default;

			default:
				throw new \Exception('Invalid tip \''.$fqn.'\'');

		}

	}

}
?>
