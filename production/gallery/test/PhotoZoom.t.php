<?php
namespace gallery;

/**
 * Une vignette de `PhotoUi::getList()` ouvre la photo en grand (`EditorZoom`, framework/editor/static/js/zoom.js) :
 * ce que zoom.js lit sur elle, et Modifier et Supprimer, que seuls l'auteur de la photo et qui gère la structure
 * reçoivent, tant qu'ils en sont membres (`Photo::canWrite()`).
 *
 * Les attributs et le `<template data-zoom-actions>` sont le contrat entre le PHP et zoom.js, que l'écran ne montre
 * pas : le test les lit sur le rendu, par le parseur HTML5, qui ne ferme pas le lien de la vignette sur les liens
 * que le template porte. Les photos passent par `PhotoLib::getBySequence()`, comme celles d'un itinéraire :
 * l'auteur nommé dans le libellé vient de la sélection de la page, pas d'un élément monté à la main.
 *
 * Décor : la structure F1 et trois de ses membres, Bruno au planning, auteur des photos, Alice qui gère la
 * structure, David qui l'observe ; Émile, qui gère F2 et partage avec Alice le réseau G3 sans être membre de F1,
 * tient lieu d'auteur sorti de la structure. Les photos sont posées dans la transaction, sur des itinéraires qui
 * n'existent pas.
 *
 * Lancement : dev/test package=gallery file=PhotoZoom
 */
class PhotoZoomTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	const ADMIN = 'decor.f1.admin@example.org';
	const AUTHOR = 'decor.f1.planning@example.org';
	const OBSERVER = 'decor.f1.observateur@example.org';
	const FORMER = 'decor.f2.admin@example.org';

	// Des itinéraires qu'aucune structure n'a, un par auteur : les photos de la transaction sont seules à les porter
	const SEQUENCES = [
		self::AUTHOR => 999999999,
		self::FORMER => 999999998
	];

	const TITLE = "Enfin un semis digne de ce nom !\nS6 était sous protection climatique, et la planche d'à côté non : elle ne ressemble à rien, et le titre passe les cent caractères.";

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Photo::model();
	}

	/**
	 * Les photos vivent dans la base de la structure : la transaction de chaque cas s'ouvre sur celle de F1.
	 */
	public function init(): void {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testAThumbnailOpensTheOriginalWithItsNeighbours(): void {

		$links = $this->render(self::OBSERVER);

		if($this->assertDecorPresent($links !== [], 'F1 et ses membres du décor') === FALSE) {
			return;
		}

		$this->assertTrue($links['container'], 'la liste est le conteneur des voisines');

		$original = new \media\GalleryUi()->getUrlByHash($links['taken']['hash']);

		$this->assertEquals($original, $links['taken']['data-zoom'], 'l\'agrandi charge l\'original, pas la vignette');
		$this->assertEquals([$original, '_blank'], [$links['taken']['href'], $links['taken']['target']], 'Ctrl ou le bouton du milieu ouvrent l\'original dans un autre onglet, que la navigation ne suit pas');


	}

	public function testTheLabelSaysTheAuthorThenTheDate(): void {

		$links = $this->render(self::OBSERVER);

		if($this->assertDecorPresent($links !== [], 'F1 et ses membres du décor') === FALSE) {
			return;
		}

		// La phrase est celle de l'écran : ce qui se vérifie ici est l'auteur nommé et la date choisie
		$author = $this->getUser(self::AUTHOR)->getName();

		foreach(['taken' => 'datée', 'uploaded' => 'sans date de prise'] as $key => $which) {
			$this->assertTrue(str_starts_with($links[$key]['data-zoom-label'], $author), 'le libellé d\'une photo '.$which.' commence par son auteur');
		}

		$this->assertTrue(str_contains($links['taken']['data-zoom-label'], \util\DateUi::textual('2021-07', \util\DateUi::MONTH_YEAR)), 'une photo datée dit le mois où elle a été prise');
		$this->assertTrue(str_contains($links['uploaded']['data-zoom-label'], \util\DateUi::numeric('2021-06-14 10:00:00', \util\DateUi::DATE)), 'sans date de prise, le jour où elle a été téléversée');

	}

	public function testTheCaptionIsTheWholeTitle(): void {

		$links = $this->render(self::OBSERVER);

		if($this->assertDecorPresent($links !== [], 'F1 et ses membres du décor') === FALSE) {
			return;
		}

		$this->assertEquals(self::TITLE, $links['taken']['data-zoom-caption'], 'la légende est le titre entier, retours à la ligne compris, sans la coupe des vignettes');
		$this->assertFalse(array_key_exists('data-zoom-caption', $links['uploaded']), 'une photo sans titre n\'a pas de légende');

	}

	public function testTheGesturesGoToWhoCanWrite(): void {

		$byUser = [];

		foreach([self::AUTHOR, self::ADMIN, self::OBSERVER] as $email) {
			$byUser[$email] = $this->render($email);
		}

		if($this->assertDecorPresent(in_array([], $byUser, TRUE) === FALSE, 'F1 et ses membres du décor') === FALSE) {
			return;
		}

		foreach([self::AUTHOR => 'l\'auteur de la photo', self::ADMIN => 'qui gère la structure'] as $email => $who) {

			$link = $byUser[$email]['taken'];
			$post = 'structure='.self::STRUCTURE.'&id='.$link['id'];

			$this->assertEquals([
				['href' => '/gallery/photo:update?'.$post],
				['data-ajax' => '/gallery/photo:doDelete', 'post' => $post, 'confirm' => TRUE]
			], $link['actions'], $who.' reçoit Modifier, qui ouvre le formulaire de la photo, et Supprimer, confirmé, qui poste sa suppression');

		}

		$this->assertEquals(NULL, $byUser[self::OBSERVER]['taken']['actions'], 'un membre qui n\'est ni l\'auteur ni gérant ne reçoit aucun geste');

	}

	/**
	 * Avant L4, son seul chemin vers les gestes passait par la page de la photo, refusée à qui n'est pas membre ;
	 * dans l'agrandi, il les recevrait de l'écran.
	 */
	public function testAnAuthorWhoLeftTheStructureLosesTheGestures(): void {

		$links = $this->render(self::FORMER, self::FORMER);

		if($this->assertDecorPresent($links !== [], 'F1, F2 et leurs membres du décor') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $links['taken']['actions'], 'l\'auteur qui n\'est plus membre de la structure ne reçoit aucun geste');

		$ePhoto = PhotoLib::getById($links['taken']['id']);

		$this->assertTrue($ePhoto['author']->is(\user\ConnectionLib::getOnline()), 'la photo est bien la sienne');
		$this->assertEquals([FALSE, FALSE], [$ePhoto->canUpdate(), $ePhoto->canDelete()], 'les routes update, doUpdate et doDelete le refusent, ModulePage les gardant par canUpdate() et canDelete()');

	}

	/**
	 * Les deux photos de `$author` rendues sous le compte `$email`, avec les gestes de leur template, et si la liste
	 * porte `data-zoom-neighbours`. Vide quand le décor manque.
	 */
	private function render(string $email, string $author = self::AUTHOR): array {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$eUserAuthor = $this->getUser($author);
		$eUser = $this->getUser($email);

		if($eStructure->empty() or $eUserAuthor->empty() or $eUser->empty()) {
			return [];
		}

		$eSequence = new \sequence\Sequence(['id' => self::SEQUENCES[$author], 'structure' => $eStructure]);

		if(Photo::model()->whereSequence($eSequence)->exists() === FALSE) {

			// Une écriture directe et non `PhotoLib::create()`, qui lirait la taille du fichier de la photo sur le disque ;
			// `build()` vérifierait l'itinéraire, qui n'existe pas, et rien de ce qu'il vérifie n'est lu ici
			foreach([['2021-07', self::TITLE, '2021-07-04 10:00:00'], [NULL, NULL, '2021-06-14 10:00:00']] as [$takenAt, $title, $createdAt]) {
				$ePhoto = new Photo([
					'structure' => $eStructure,
					'sequence' => $eSequence,
					'series' => new \series\Series(),
					'task' => new \series\Task(),
					'author' => $eUserAuthor,
					// Le vingtième caractère d'un hash dit le format de l'image, ici JPEG
					'hash' => substr(sha1($createdAt), 0, 19).'j',
					'title' => $title,
					'width' => 1500,
					'height' => 1000,
					'takenAt' => $takenAt,
					'createdAt' => $createdAt
				]);
				Photo::model()->insert($ePhoto);
			}

		}

		\user\ConnectionLib::setOnline($eUser);

		$cPhoto = PhotoLib::getBySequence($eSequence);

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.new PhotoUi()->getList($cPhoto), LIBXML_NOERROR);

		$result = [
			'container' => $document->querySelectorAll('div.gallery-photos[data-zoom-neighbours]')->length === 1
		];

		foreach($cPhoto as $ePhoto) {

			$attributes = ['id' => $ePhoto['id'], 'hash' => $ePhoto['hash']];

			$link = $document->querySelector('figure[data-id="'.$ePhoto['id'].'"] > a');
			$template = $document->querySelector('figure[data-id="'.$ePhoto['id'].'"] > a > template[data-zoom-actions]');

			foreach($link->attributes as $attribute) {
				$attributes[$attribute->name] = $attribute->value;
			}

			// zoom.js ne lit que le template enfant direct du lien
			if($template === NULL) {
				$attributes['actions'] = NULL;
			} else {
				$attributes['actions'] = [];
				// Le contenu d'un template n'est pas dans l'arbre du document : il se relit comme un fragment
				$content = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$template->innerHTML, LIBXML_NOERROR);
				foreach($content->querySelectorAll('a') as $action) {
					$attributes['actions'][] = $action->hasAttribute('href') ?
						['href' => $action->getAttribute('href')] :
						[
							'data-ajax' => $action->getAttribute('data-ajax'),
							'post' => 'structure='.$action->getAttribute('post-structure').'&id='.$action->getAttribute('post-id'),
							'confirm' => $action->hasAttribute('data-confirm')
						];
				}
			}

			$result[$ePhoto['takenAt'] === NULL ? 'uploaded' : 'taken'] = $attributes;

		}

		return $result;

	}

	private function getUser(string $email): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

}
?>
