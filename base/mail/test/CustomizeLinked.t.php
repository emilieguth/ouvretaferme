<?php
namespace mail;

require_once __DIR__.'/../../../main/learning/test/LearningDateFixture.t.php';

/**
 * L'e-mail du lien de la visio, personnalisé par le panneau de ce package : le modèle enregistré part
 * dans l'e-mail réel, le haut reste au code, et seul un propriétaire du réseau écrit.
 *
 * Le rendu fin du modèle est dans `learning/test/DateLinkedMail.t.php`.
 *
 * Lancement : dev/test package=mail file=CustomizeLinked
 */
class CustomizeLinkedTest extends \learning\LearningDateFixtureTest {

	public function testRoundTrip(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(\learning\Course::REMOTE);
		$eDate = $this->createDate($eCourse, 5);
		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->createPerson());

		[$title] = \learning\DateEnrollmentLib::getMails($this->getLine($eDateEnrollment['id']), 'linkMailed')[0]['content'];

		$this->assertTrue(str_starts_with($title, s("Le lien de la visio")), 'sans modèle, le titre du code : '.$title);

		// Hors de `build()`, qui juge le titre et le texte du formulaire : ce test lit ce qui a été écrit.
		CustomizeLib::create($this->getCustomize());

		$this->assertEquals(['Votre visio @date', 'Le texte du réseau pour @formation.'], \learning\CommunityLib::getMailTemplate($this->eStructureNetwork, \learning\DateEnrollment::CUSTOMIZE_LINKED), 'le modèle se relit');

		[$title, $text] = \learning\DateEnrollmentLib::getMails($this->getLine($eDateEnrollment['id']), 'linkMailed')[0]['content'];

		$this->assertTrue(str_starts_with($title, 'Votre visio '), 'le titre écrit par le réseau : '.$title);
		$this->assertTrue(str_contains($text, 'Le texte du réseau pour '.$eCourse['name'].'.'), 'et son texte : '.$text);
		$this->assertTrue(str_contains($text, s("Rejoindre la visio")), 'le haut de l\'e-mail reste : '.$text);
		$this->assertTrue(str_contains($text, 'Un empêchement ?'), 'et l\'annulation : '.$text);

		// Hors du Lib, qui n'écrit cette trace qu'à l'envoi : le décor pose une personne qui a reçu le lien.
		\learning\DateEnrollment::model()->update($eDateEnrollment, ['linkMailedAt' => \Clock::datetime()]);

		[, $text] = \learning\DateEnrollmentLib::getMails($this->getLine($eDateEnrollment['id']), 'confirmed')[0]['content'];

		$this->assertTrue(str_contains($text, 'Le texte du réseau pour '.$eCourse['name'].'.'), 'une confirmation qui porte le lien porte aussi le texte du réseau : '.$text);

		$eDateEnrollmentAwaiting = $this->enrollConfirmed($eDate, $this->createPerson());

		[, $text] = \learning\DateEnrollmentLib::getMails($this->getLine($eDateEnrollmentAwaiting['id']), 'confirmed')[0]['content'];

		$this->assertFalse(str_contains($text, 'Le texte du réseau'), 'sans le lien, la confirmation reste sans lui : '.$text);

	}

	/**
	 * L'aperçu ne dépend d'aucune date tant que le réseau n'en a pas, et rend ce qui partira.
	 */
	public function testPreview(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomize = $this->getCustomize();
		$declaration = CustomizeTypeLib::get(\learning\DateEnrollment::CUSTOMIZE_LINKED);

		$eCourse = $this->seed(\learning\Course::REMOTE);
		$this->createDate($eCourse, 5);
		$eDate = $this->createDate($eCourse, 3);
		\learning\DateLib::cancel($this->createDate($eCourse, 2));

		$eDateEnrollmentExample = CustomizeTypeLib::getExample($eCustomize);

		$this->assertEquals($eDate['id'], $eDateEnrollmentExample['date']['id'], 'la prochaine date du réseau qui porte un lien, jamais une date annulée');
		$this->assertFalse($eDateEnrollmentExample->exists(), 'et aucune ligne réelle');

		$eDateEarlier = $this->createDate($eCourse, 4);

		$this->assertEquals($eDateEarlier['id'], CustomizeTypeLib::getExample($eCustomize, $eDateEarlier['id'])['date']['id'], 'la date d\'où l\'on vient');

		$eDateOutside = \learning\Date::model()
			->select('id')
			->whereCourse('IN', \learning\Course::model()->select('id')->whereCommunity('!=', $this->eStructureNetwork)->getSql())
			->whereLink('!=', NULL)
			->get();

		if($eDateOutside->notEmpty()) {
			$this->assertEquals($eDate['id'], CustomizeTypeLib::getExample($eCustomize, $eDateOutside['id'])['date']['id'], 'jamais une date d\'un autre réseau');
		}

		$eDatePast = $this->moveDate($this->createDate($eCourse, 1), -20);
		\learning\DateLib::cancel($this->moveDate($this->createDate($eCourse, 1), -10));

		// Hors du Lib, qui annule une date à la fois avec ses inscriptions : le décor ne garde ouvertes que des dates passées.
		\learning\Date::model()
			->whereCourse('IN', \learning\Course::model()->select('id')->whereCommunity($this->eStructureNetwork)->getSql())
			->whereStartAt('>=', \Clock::datetime())
			->update(['status' => \learning\Date::CANCELED]);

		$this->assertEquals($eDatePast['id'], CustomizeTypeLib::getExample($eCustomize)['date']['id'], 'sans date à venir, la dernière date passée non annulée');

		$body = new CustomizeUi()->createDeclared($eCustomize, $declaration['ui'], $eDateEnrollmentExample, $declaration['mail'], $declaration['label'], $eDateEarlier['id'])->body;

		$this->assertEquals(1, preg_match('#<input(?=[^>]*name="example")(?=[^>]*value="'.$eDateEarlier['id'].'")[^>]*>#', $body), 'l\'aperçu garde la date d\'où l\'on vient');

		[$title, $text] = CustomizeUi::getDeclaredMail($eCustomize, $declaration['ui'], $eDateEnrollmentExample, $declaration['mail']);

		$this->assertTrue(str_starts_with($title, 'Votre visio '), 'l\'aperçu lit le titre en cours : '.$title);
		$this->assertTrue(str_contains($text, 'Le texte du réseau pour '.$eCourse['name'].'.'), 'et le texte en cours : '.$text);
		$this->assertTrue(str_contains($text, s("Rejoindre la visio")), 'sous le bouton de la visio : '.$text);

		$body = new CustomizeUi()->createDeclared($eCustomize, $declaration['ui'], $eDateEnrollmentExample, $declaration['mail'], $declaration['label'])->body;

		$this->assertTrue(str_contains($body, 'data-preview="/mail/customize:doPreview"'), 'le formulaire appelle l\'aperçu');

	}

	/**
	 * Une date qui n'a aucun lien ne sert pas d'exemple : l'aperçu en fabrique une, jamais écrite.
	 */
	public function testPreviewWithoutDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomize = $this->getCustomize();
		$declaration = CustomizeTypeLib::get(\learning\DateEnrollment::CUSTOMIZE_LINKED);

		// Hors de `build()`, qui vérifierait la forme d'une adresse qu'on efface, et du Lib, qui écrit une date à la fois : le décor retire tous les liens du réseau de test.
		\learning\Date::model()
			->whereCourse('IN', \learning\Course::model()->select('id')->whereCommunity($this->eStructureNetwork)->getSql())
			->update(['link' => NULL]);

		$eDateEnrollmentExample = CustomizeTypeLib::getExample($eCustomize);

		$this->assertFalse($eDateEnrollmentExample['date']->exists(), 'une date fabriquée');

		[, $text] = CustomizeUi::getDeclaredMail($eCustomize, $declaration['ui'], $eDateEnrollmentExample, $declaration['mail']);

		$this->assertTrue(str_contains($text, 'https://visio.example.org/exemple'), 'qui porte un lien d\'exemple : '.$text);

	}

	/**
	 * L'envoi s'ouvre au staff du réseau, le texte de l'e-mail reste à ses propriétaires.
	 */
	public function testRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomize = $this->getCustomize();

		$this->assertTrue($eCustomize->acceptWrite(), 'un réseau peut porter cet e-mail');

		$eCustomize['structure'] = new \structure\Structure(['id' => $this->eStructureNetwork['id']]);

		$this->assertTrue($eCustomize->acceptWrite(), 'y compris réduit à l\'identifiant, tel que la suppression le relit');

		$eCustomize['structure'] = $this->eStructureNetwork;

		$this->actAs($this->eUserAdmin);

		// « Personnaliser l'e-mail », dans le panneau d'un envoi, pose les mêmes deux questions que le panneau (`MailTemplateUi::getCustomizeButton()`).
		$this->assertFalse($this->eStructureNetwork->canManage(), 'le conseiller du réseau n\'en est pas propriétaire, et l\'envoi ne lui propose pas de modifier l\'e-mail');
		$this->assertFalse($eCustomize->canRead(), 'et le panneau lui est fermé');

		$eUserOwner = $this->createPerson();
		$this->join($eUserOwner, $this->eStructureNetwork);
		$this->actAs($eUserOwner);
		$this->forgetMemoization();

		$this->assertTrue($this->eStructureNetwork->canManage(), 'une personne qui administre le réseau en est propriétaire');
		$this->assertTrue($eCustomize->canRead() and $eCustomize->acceptWrite(), 'et le panneau lui est ouvert, comme l\'envoi le lui propose');

		$eCustomizeFarm = new Customize(['structure' => $this->eStructureFarm, 'type' => \learning\DateEnrollment::CUSTOMIZE_LINKED, 'shop' => new \shop\Shop()]);

		$this->assertFalse($eCustomizeFarm->acceptWrite(), 'une ferme ne le porte pas');

	}

	private function getCustomize(): Customize {

		return new Customize([
			'structure' => $this->eStructureNetwork,
			'type' => \learning\DateEnrollment::CUSTOMIZE_LINKED,
			'shop' => new \shop\Shop(),
			'subject' => 'Votre visio @date',
			'template' => 'Le texte du réseau pour @formation.'
		]);

	}

}
?>
