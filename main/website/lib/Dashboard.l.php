<?php
namespace website;

/**
 * Ce que le package `website` apporte à l'accueil : les dernières nouvelles du blog de Ouvretaferme
 * (L40, piste D retenue le 2026-10-12, le reste arbitré), que l'entrée
 * « Les nouveautés » du groupe Bureau ouvre sur sa page (L50).
 *
 * Elles parlent du produit et non de la structure : elles occupent l'emplacement `NEWS`, hors de tout
 * univers, et se lisent dans la base de la structure du blog (`WebsiteSetting::BLOG_STRUCTURE`). Pour qui lit la
 * communauté, les annonces de son salon des nouveautés les remplacent (`loadNews()`).
 */
class DashboardLib {

	/**
	 * Combien de nouvelles la page montre : la dernière à la une, puis les onze précédentes en cartes (L210,
	 * retenu le 2026-11-19). Une seule lecture quel que soit le nombre, `NewsLib::getLastForBlog()` les
	 * prenant d'une requête ; l'entrée « Les nouveautés » du menu ne regarde que s'il y en a une.
	 */
	const int NEWS_MAX = 12;

	public static function getBlocks(): array {
		return [];
	}

	/**
	 * `canRead` est le défaut : les nouvelles ne disent rien de la structure, tout membre les voit,
	 * gestionnaire ou non. Une heure de cache : le blog publie environ une nouvelle par semaine.
	 */
	public static function getContributions(): array {

		return [
			'website-news' => [
				'slot' => \dashboard\DashboardSetting::NEWS,
				'cache' => 3600
			]
		];

	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'website-news' => self::loadNews()
		};

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			'website-news' => ($data === NULL) ? self::getNewsUrl() : $data['url']
		};

	}

	/**
	 * Les annonces du salon des nouveautés de la communauté pour qui la lit (`\main\ForumLib::getNews()`), sinon les
	 * nouvelles du blog, avec l'adresse de leur source. Une annonce porte l'image que son sujet retient, et pas de chapeau ; sans
	 * image, sa carte n'a pas de couverture (`placeholder`), quand une nouvelle du blog sans image garde l'aplat de la
	 * marque qui tient le rang de ses cartes (L210).
	 */
	private static function loadNews(): ?array {

		$forumNews = \main\ForumLib::getNews(\user\ConnectionLib::getOnline(), self::NEWS_MAX);

		if($forumNews !== NULL) {

			$news = [];

			foreach($forumNews['news'] as $item) {
				$news[] = $item + [
					'external' => FALSE,
					'placeholder' => FALSE,
					'xyz' => NULL,
					'xyzVersion' => NULL,
					'intro' => NULL
				];
			}

			return [
				'url' => $forumNews['url'],
				'news' => $news
			];

		}

		$news = self::getNews(NewsLib::getLastForBlog(self::NEWS_MAX));

		if($news === NULL) {
			return NULL;
		}

		return [
			'url' => WebsiteSetting::BLOG_URL,
			'news' => $news
		];

	}

	/**
	 * L'adresse de la source quand la page n'a pas lu ses nouvelles (`\dashboard\DashboardLib::loadNewsUrls()`) : le
	 * salon des nouveautés pour qui en lit une annonce, le blog sinon, comme `loadNews()` en décide.
	 */
	private static function getNewsUrl(): string {

		$forumNews = \main\ForumLib::getNews(\user\ConnectionLib::getOnline(), 1);

		return ($forumNews === NULL) ? WebsiteSetting::BLOG_URL : $forumNews['url'];

	}

	/**
	 * Les nouvelles rendues en scalaires, ou `NULL` quand le blog n'en a publié aucune : l'emplacement est
	 * alors absent, plutôt qu'un cadre vide.
	 *
	 * Chacune porte son image et son chapeau, que la page montre en cartes.
	 */
	public static function getNews(\Collection $cNews): ?array {

		if($cNews->empty()) {
			return NULL;
		}

		$news = [];

		foreach($cNews as $eNews) {

			$news[] = [
				'id' => $eNews['id'],
				'title' => $eNews['title'],
				'url' => WebsiteSetting::BLOG_URL.'#news-'.$eNews['id'],
				'external' => TRUE,
				'placeholder' => TRUE,
				'publishedAt' => $eNews['publishedAt'],
				'image' => NULL
			] + self::getCover($eNews['content']);

		}

		return $news;

	}

	/**
	 * L'image et le chapeau d'une nouvelle, lus dans son contenu : l'illustration d'un article est celle
	 * que son auteur a posée en l'écrivant, et une image saisie à part pourrait la contredire. L'image est la première `<image>` d'une
	 * `<figure>` qui porte un `xyz`, donc un média de l'éditeur, et le chapeau le premier paragraphe qui
	 * se lit comme une phrase (`isIntro()`). L'un comme l'autre peut manquer.
	 *
	 * La lecture vit ici et non dans `editor` : elle ne sert qu'au blog, et `XmlLib::extractImages()`
	 * attend des adresses `/photo/` qu'un média de l'éditeur ne porte pas.
	 *
	 * @return array ['xyz' => ?string, 'xyzVersion' => ?int, 'intro' => ?string]
	 */
	public static function getCover(string $content): array {

		$cover = [
			'xyz' => NULL,
			'xyzVersion' => NULL,
			'intro' => NULL
		];

		// Un contenu que l'éditeur n'a pas su écrire ne doit pas faire tomber l'accueil : il n'a ni image
		// ni chapeau, comme `XmlLib::extractImages()` le traite. Le réglage de libxml vaut pour tout le
		// processus, d'où sa restauration aussitôt la lecture faite. Un contenu vide se traite à part :
		// `loadXML()` lève une `ValueError` sur une chaîne vide au lieu de rendre FALSE.
		if($content === '') {
			return $cover;
		}

		$errors = libxml_use_internal_errors(TRUE);

		$dom = new \DOMDocument();
		$loaded = $dom->loadXML($content, LIBXML_NOERROR | LIBXML_NOBLANKS);

		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		if($loaded === FALSE) {
			return $cover;
		}

		foreach($dom->documentElement->childNodes as $node) {

			if(
				$cover['xyz'] === NULL and
				$node->nodeName === 'figure'
			) {

				foreach($node->childNodes as $mediaNode) {

					if(
						$mediaNode->nodeName === 'image' and
						$mediaNode->getAttribute('xyz') !== ''
					) {
						$cover['xyz'] = $mediaNode->getAttribute('xyz');
						$cover['xyzVersion'] = (int)$mediaNode->getAttribute('xyz-version');
						break;
					}

				}

			}

			if(
				$cover['intro'] === NULL and
				$node->nodeName === 'p' and
				self::isIntro($node)
			) {
				$cover['intro'] = trim($node->textContent);
			}

		}

		return $cover;

	}

	/**
	 * Un paragraphe fait-il un chapeau ? Les articles ouvrent souvent sur une ligne qui ne se lit pas seule,
	 * relevé sur les douze dernières le 2026-11-19 : une adresse (« Le détail complet : https://… »), l'amorce
	 * d'une liste qui finit par un deux-points, ou un lien seul (« Découvrir le plan 3D de ma ferme »). Le
	 * chapeau prend alors le paragraphe suivant.
	 */
	private static function isIntro(\DOMNode $node): bool {

		$text = trim($node->textContent);

		if(
			$text === '' or
			str_contains($text, '://') or
			str_ends_with($text, ':')
		) {
			return FALSE;
		}

		// Le texte hors des liens : vide, le paragraphe n'est qu'un lien.
		$outside = '';

		foreach($node->childNodes as $childNode) {

			if($childNode->nodeName !== 'a') {
				$outside .= $childNode->textContent;
			}

		}

		return (trim($outside) !== '');

	}

}
?>
