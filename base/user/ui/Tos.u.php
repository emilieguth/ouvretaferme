<?php
namespace user;

/**
 * La fenêtre qui présente une nouvelle version des CGU : ce qui change, bloc par bloc, une ligne par
 * changement, dite telle qu'elle s'applique, et un cachet « Nouveau » sur ce que la version apporte.
 *
 * Le contenu décrit la version 2 (16 novembre 2026) : une version suivante réécrit `getBlocks()`.
 *
 * Deux états, que rend `TosLib::acceptOnUse()` :
 * - `ANNOUNCED`, une version pas encore en vigueur : la fenêtre demande l'acceptation et ne se ferme
 *   que par « J'accepte », jamais par une croix ni Échap ;
 * - `EFFECTIVE`, une version déjà acceptée en continuant : la fenêtre présente une fois ce qui a changé
 *   et se ferme par « J'ai compris », qui n'écrit rien.
 * Les deux disent comment refuser.
 */
class TosUi {

	public function getTrigger(): string {

		return '<div onrender="new Ajax.Query().method(\'get\').url(\'/user/tos\').fetch()"></div>';

	}

	/**
	 * Les liens et les dates des dernières CGU et CGV, pour une phrase qui les nomme (`linkUse`, `dateUse`,
	 * `linkSale`, `dateSale`).
	 */
	public static function getLatestLinks(): array {

		return [
			'linkUse' => '<a href="'.\Asset::getPath('main', 'document/cgu.pdf').'" target="_blank" data-ajax-navigation="never">',
			'dateUse' => \util\DateUi::numeric(UserSetting::$tosDatedAt[array_key_last(UserSetting::$tos)], \util\DateUi::DATE),
			'linkSale' => '<a href="'.\Asset::getPath('main', 'document/cgv.pdf').'" target="_blank" data-ajax-navigation="never">',
			'dateSale' => \util\DateUi::numeric(\structure\StructureSetting::$termsDatedAt[array_key_last(\structure\StructureSetting::$terms)], \util\DateUi::DATE),
		];

	}

	/**
	 * La ligne posée sous un envoi qu'une IA peut lire, tant que la personne connectée n'a pas accepté la dernière
	 * version des CGU, ou celle des CGV pour la structure : l'envoi accepte les deux (`TosLib::acceptOnFeature()`),
	 * donc la ligne le dit au moment du geste. Pour un envoi qui part sans écran, par l'API, elle se pose au-dessus
	 * du bouton qui crée la clé.
	 */
	public function getFeature(string $feature): string {
		return '<p class="util-annotation mt-1 mb-0">'.$this->getFeatureText($feature).'</p>';
	}

	/**
	 * La phrase seule, pour un emplacement qui porte déjà sa propre typographie : la seconde ligne d'une proposition
	 * de la saisie, le corps d'un panneau de confirmation.
	 */
	public function getFeatureText(string $feature): string {

		$links = self::getLatestLinks();

		return match($feature) {
			Tos::PROOF => s("En déposant vos justificatifs, vous acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Vos justificatifs peuvent être lus par l'intelligence artificielle de Mistral ou d'Anthropic, sur leurs serveurs.", $links),
			Tos::ACCOUNTING_HELP => s("En envoyant votre demande, vous acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Vos documents peuvent être lus par l'intelligence artificielle de Mistral ou d'Anthropic, sur leurs serveurs.", $links),
			Tos::BANK_STATEMENT => s("En important des relevés PDF, vous acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Vos relevés peuvent être lus par l'intelligence artificielle de Mistral, sur ses serveurs.", $links),
			Tos::SALES_IMPORT => s("En faisant lire ces fichiers, vous acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Vos fichiers peuvent être lus par l'intelligence artificielle de Mistral ou d'Anthropic, sur leurs serveurs.", $links),
			Tos::LOAN => s("En faisant lire ce document, vous acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Votre document peut être lu par l'intelligence artificielle de Mistral, sur ses serveurs.", $links),
			Tos::PROOF_EMAIL => s("Avant d'utiliser cette fonctionnalité, vous acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Vos justificatifs peuvent être lus par l'intelligence artificielle de Mistral ou d'Anthropic, sur leurs serveurs.", $links),
			Tos::PROOF_API => s("En ouvrant l'accès à vos justificatifs par l'API, vous acceptez les <linkUse>conditions générales d'utilisation du&nbsp;{dateUse}</linkUse> et les <linkSale>conditions générales de vente du&nbsp;{dateSale}</linkSale>. Les justificatifs envoyés par l'API peuvent être lus par l'intelligence artificielle de Mistral ou d'Anthropic, sur leurs serveurs.", $links),
		};

	}

	public function getPanel(string $effectiveAt, string $state, string $url): \Panel {

		\Asset::css('user', 'tos.css');
		\Asset::js('main', 'piles.js');

		$date = \util\DateUi::textual($effectiveAt, \util\DateUi::DAY_MONTH);

		$h = '<div class="user-tos-head">';
			$h .= '<h2>'.match($state) {
				TosLib::ANNOUNCED => s("Les conditions générales de {siteName} évoluent"),
				TosLib::EFFECTIVE => s("Les conditions générales de {siteName} ont évolué")
			}.'</h2>';
			$h .= '<p class="user-tos-intro">'.match($state) {
				TosLib::ANNOUNCED => s("Au {date}, la SAS OTF reprend le logiciel et de nouvelles offres arrivent.", ['date' => $date]),
				TosLib::EFFECTIVE => s("Depuis le {date}, la SAS OTF porte le logiciel et de nouvelles offres sont arrivées.", ['date' => $date])
			}.' '.s("Nous avions tout expliqué dans l'article <link>Où en sommes-nous avec Ouvretaferme&nbsp;?</link>", ['link' => '<a href="https://blog.ouvretaferme.org/#news-561" target="_blank">']).'</p>';
			$h .= '<p>'.match($state) {
				TosLib::ANNOUNCED => s("Voici un résumé de ce qui change au {date}", ['date' => $date]),
				TosLib::EFFECTIVE => s("Voici un résumé de ce qui a changé le {date}", ['date' => $date])
			}.'</p>';
		$h .= '</div>';

		$h .= '<div class="util-piles" data-pile-width="22" onrender="MainPiles.stack(this)">';

			foreach($this->getBlocks() as $block) {
				$h .= $this->getBlock($block);
			}

		$h .= '</div>';

		return new \Panel(
			id: 'user-tos',
			body: $h,
			footer: $this->getFooter($state, $url),
			close: 'never',
			layer: FALSE
		);

	}

	protected function getBlock(array $block): string {

		$h = '<section class="util-card">';

			$h .= \main\DesignUi::getTitle('h4', $block['title'].' '.$block['emoji']);

			foreach($block['changes'] as $change) {
				$h .= $this->getChange($change);
			}

		$h .= '</section>';

		return $h;

	}

	protected function getChange(array $change): string {

		$h = '<div class="user-tos-change">';

			$h .= '<div>';

				$h .= $change['text'];

				if($change['action'] !== NULL) {
					$h .= '<a href="'.$change['href'].'" class="user-tos-change-action">'.$change['action'].'</a>';
				}

			$h .= '</div>';

			if($change['new']) {
				$h .= '<span class="util-stamp util-stamp-new">'.s("Nouveau").'</span>';
			}

		$h .= '</div>';

		return $h;

	}

	protected function getFooter(string $state, string $url): string {

		$h = '<div class="user-tos-footer">';

			$h .= match($state) {
				TosLib::ANNOUNCED => '<a data-ajax="/user/tos:doAccept" class="btn btn-lg btn-primary">'.s("J'accepte").'</a>',
				TosLib::EFFECTIVE => '<a onclick="Lime.Panel.closeLast()" class="btn btn-lg btn-primary">'.s("J'ai compris").'</a>'
			};

			$h .= '<a href="'.$url.'" target="_blank" class="btn btn-lg btn-outline-primary">'.s("Lire le texte intégral").'</a>';

			if($state === TosLib::ANNOUNCED) {
				$h .= '<a data-ajax="/user/tos:doLater" class="user-tos-later">'.s("Plus tard").'</a>';
			}

			// Le refus mène à la suppression du compte, qui ne se demande pas là où le compte ne se règle pas sur place
			if(UserSetting::$accountOpen) {

				$link = ['link' => '<a data-ajax="/user/tos:doLater" post-close="1">'];

				$h .= '<p class="user-tos-refuse">'.match($state) {
					TosLib::ANNOUNCED => s("Vous ne souhaitez pas les accepter ? Vous pouvez <link>exporter vos données et supprimer votre compte</link>.", $link),
					TosLib::EFFECTIVE => s("Vous ne souhaitez pas continuer avec ces conditions ? Vous pouvez <link>exporter vos données et supprimer votre compte</link>.", $link)
				}.'</p>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function change(string $text, bool $new = FALSE, ?string $action = NULL, ?string $href = NULL): array {

		return [
			'text' => $text,
			'new' => $new,
			'action' => $action,
			'href' => $href
		];

	}

	/**
	 * `new` marque ce que la version apporte. Une règle déjà appliquée avant d'entrer au texte, comme le
	 * partage des données, n'en porte pas. Les liens mènent aux adresses en /ferme/x/, qui font choisir
	 * la structure à qui en a plusieurs.
	 */
	protected function getBlocks(): array {

		$urlOffers = \main\SiteUi::getSitePage('offers');

		return [
			[
				'emoji' => '🏢',
				'title' => s("Qui édite {siteName}"),
				'changes' => [
					$this->change(s("Le logiciel {siteName} est maintenant porté par la SAS OTF.")),
				]
			],
			[
				'emoji' => '💶',
				'title' => s("Les offres"),
				'changes' => [
					$this->change(s("Les modules Production et Vente et l'entraide entre producteurs restent gratuits, dans l'offre Essentiel.")),
					$this->change(s("La comptabilité, la liaison bancaire et les cahiers de caisse passent dans l'offre Gestion, à 10&nbsp;€&nbsp;HT par mois soit 120&nbsp;€&nbsp;HT par an.")),
					$this->change(s("Une nouvelle offre Pilotage est proposée à 25&nbsp;€&nbsp;HT par mois, soit 300&nbsp;€&nbsp;HT par an et ajoute de nouvelles fonctionnalités (tableaux de bord, notifications...)."), new: TRUE),
					$this->change(s("Si votre structure a soutenu l'association en y adhérant en 2025 ou 2026, une remise de 20&nbsp;€&nbsp;HT sera automatiquement appliquée lors de la souscription d'une offre Gestion, Pilotage ou Intégrale."), new: TRUE),
					$this->change(s("L'offre Communauté, portée par la FRAB AuRA, ouvre un accompagnement personnalisé, des formations et des échanges thématiques entre producteurs, à 9&nbsp;€&nbsp;HT par mois, soit 108&nbsp;€&nbsp;HT par an."), new: TRUE, action: ($urlOffers === NULL) ? NULL : s("Voir les offres"), href: $urlOffers),
				]
			],
			[
				'emoji' => '🤝',
				'title' => s("Les données que vous partagez"),
				'changes' => [
					$this->change(s("Vous choisissez une à une les fonctionnalités mises en commun (relevés de prix, bibliothèque de cultures, paniers et prix au détail). Tant que vous n'avez rien choisi, vos données n'y sont pas versées."), action: s("Choisir dans Partage des données"), href: '/ferme/x/partage-des-donnees'),
					$this->change(s("Vos saisies aident à suggérer des comptes et des catégories à tous, sous une forme agrégée. Vous pouvez le refuser à tout moment."), action: s("Choisir dans Partage des données"), href: '/ferme/x/partage-des-donnees'),
				]
			],
			[
				'emoji' => '📦',
				'title' => s("Si vous fermez votre compte"),
				'changes' => [
					$this->change(s("Vous avez 90 jours au lieu de 30 jours pour exporter vos données après la demande de suppression de votre compte."), new: TRUE),
				]
			],
			[
				'emoji' => '🤖',
				'title' => s("Les accès automatisés"),
				'changes' => [
					$this->change(s("Un robot, un script ou une extension qui agit avec vos identifiants est interdit. L'API restera le seul accès automatisé dès qu'elle sera disponible."), new: TRUE),
				]
			],
			[
				'emoji' => '📣',
				'title' => s("Les prochains changements"),
				'changes' => [
					$this->change(s("Le retrait d'une fonctionnalité de votre offre sera annoncé 60 jours avant le changement et vous pourrez demander un remboursement au prorata le cas échéant."), new: TRUE),
				]
			],
		];

	}

}
?>
