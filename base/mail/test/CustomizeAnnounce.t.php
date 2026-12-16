<?php
namespace mail;

require_once __DIR__.'/../../../main/learning/test/LearningDateFixture.t.php';

/**
 * L'e-mail d'annonce d'une formation, personnalisé par le panneau de ce package : l'aperçu se fait sur
 * une formation du groupe qui personnalise, jamais d'un autre, et sur un destinataire fabriqué.
 *
 * Le compte et l'e-mail de test de l'annonce sont éprouvés par `learning/test/ShareAnnounce.t.php`.
 *
 * Lancement : dev/test package=mail file=CustomizeAnnounce
 */
class CustomizeAnnounceTest extends \learning\LearningDateFixtureTest {

	/**
	 * La formation d'où l'on vient, à défaut la dernière publiée, toujours du réseau qui personnalise
	 * (condition C3 du lot G131-1). Le destinataire n'a ni compte ni adresse.
	 */
	public function testExample(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomize = $this->getCustomize();

		$eCourseEarlier = $this->seed();
		$eCourse = $this->createCourse($this->eStructureNetwork, \learning\Course::PUBLISHED, \learning\Course::PRIVATE);

		$this->assertEquals($eCourse['id'], CustomizeTypeLib::getExample($eCustomize)['id'], 'la dernière formation publiée du réseau');
		$this->assertEquals($eCourseEarlier['id'], CustomizeTypeLib::getExample($eCustomize, $eCourseEarlier['id'])['id'], 'la formation d\'où l\'on vient');

		// Une formation publiée de l'école du décor, un autre groupe que le réseau
		$eCourseOutside = $this->createCourse($this->getCommunity(self::COMMUNITY_EDUCATION), \learning\Course::PUBLISHED, \learning\Course::PRIVATE);

		$this->assertEquals($eCourse['id'], CustomizeTypeLib::getExample($eCustomize, $eCourseOutside['id'])['id'], 'jamais la formation d\'un autre groupe');

		$eUser = CustomizeTypeLib::getExample($eCustomize)['eUserAnnounce'];

		$this->assertFalse($eUser->exists(), 'un destinataire fabriqué');
		$this->assertFalse($eUser->offsetExists('email'), 'sans adresse');

	}

	/**
	 * L'aperçu lit le titre et le texte en cours, au-dessus des faits de la formation, qui restent au code.
	 */
	public function testPreview(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCustomize = $this->getCustomize();
		$declaration = CustomizeTypeLib::get(\learning\Share::CUSTOMIZE_ANNOUNCE);

		$eCourse = $this->seed();

		[$title, , $html] = CustomizeUi::getDeclaredMail($eCustomize, $declaration['ui'], CustomizeTypeLib::getExample($eCustomize), $declaration['mail']);

		$this->assertEquals('Découvrez '.$eCourse['name'], $title, 'le titre en cours');
		$this->assertTrue(str_contains($html, 'Le texte du réseau pour '.encode($eCourse['name']).'.'), 'le texte en cours : '.$html);
		$this->assertTrue(str_contains($html, s("Voir la formation et s'inscrire")), 'le bouton reste au code');

	}

	/**
	 * Un groupe de formation sans formation publiée : l'aperçu en fabrique une, et nomme la promotion
	 * que le stagiaire recevrait.
	 */
	public function testPreviewSection(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureEducation = $this->getCommunity(self::COMMUNITY_EDUCATION);

		// Hors du Lib, qui dépublie une formation à la fois avec ses partages : le décor ne laisse au groupe aucune formation publiée.
		\learning\Course::model()
			->whereCommunity($eStructureEducation)
			->whereStatus(\learning\Course::PUBLISHED)
			->update(['status' => \learning\Course::DRAFT]);

		$eCustomize = new Customize([
			'structure' => $eStructureEducation,
			'type' => \learning\Share::CUSTOMIZE_ANNOUNCE,
			'shop' => new \shop\Shop(),
			'subject' => NULL,
			'template' => 'Pour @promotion, jusqu\'au @echeance.'."\n\n".'@formation vous attend.'
		]);

		$declaration = CustomizeTypeLib::get(\learning\Share::CUSTOMIZE_ANNOUNCE);
		$eCourseExample = CustomizeTypeLib::getExample($eCustomize);

		$this->assertFalse($eCourseExample->exists(), 'une formation fabriquée');

		[$title, , $html] = CustomizeUi::getDeclaredMail($eCustomize, $declaration['ui'], $eCourseExample, $declaration['mail']);

		$this->assertEquals('Une nouvelle formation pour votre promotion', $title, 'sans titre écrit, celui du code');
		$this->assertTrue(str_contains($html, encode(s("Nom de la formation")).' vous attend.'), 'le nom d\'exemple : '.$html);
		$this->assertFalse(str_contains($html, 'Pour '), 'sans échéance, le paragraphe qui la cite ne part pas : '.$html);

	}

	/**
	 * Le texte enregistré part dans l'annonce réelle, lu en base et jamais du formulaire, et chaque
	 * valeur qu'il cite part encodée (condition C2 du lot G131-1). `claimAnnounce()` rend les e-mails
	 * sans les envoyer.
	 */
	public function testTemplateEncoded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eCourse = $this->seed();

		$eCourse->build(['name'], ['name' => 'zzTest <i>formation</i>']);
		\learning\CourseLib::update($eCourse, ['name']);

		// Hors de `build()`, qui juge le titre et le texte du formulaire : ce test pose ce que le réseau aurait écrit.
		CustomizeLib::create(new Customize([
			'structure' => $this->eStructureNetwork,
			'type' => \learning\Share::CUSTOMIZE_ANNOUNCE,
			'shop' => new \shop\Shop(),
			'subject' => 'Découvrez @formation',
			'template' => '<script>x</script> Pour vous, @formation.'
		]));

		$this->assertEquals([], $this->shareNetwork($eCourse), 'décor : formation ouverte aux membres du réseau');

		$this->forgetMemoization();

		$mails = array_column(\learning\ShareLib::claimAnnounce($eCourse), 'content', 'to');

		if($this->assertDecorPresent(isset($mails[self::EMAIL_READER]), 'l\'annonce au lecteur, membre du réseau') === FALSE) {
			return;
		}

		[$title, , $html] = $mails[self::EMAIL_READER];

		$this->assertEquals('Découvrez zzTest <i>formation</i>', $title, 'le titre du réseau, en texte');
		$this->assertTrue(str_contains($html, '&lt;script&gt;x&lt;/script&gt; Pour vous, zzTest &lt;i&gt;formation&lt;/i&gt;.'), 'le texte et la valeur encodés : '.$html);
		$this->assertFalse(str_contains($html, '<script>'), 'aucune balise du texte ne passe');

	}

	/**
	 * La version publique n'a pas ce package : le texte enregistré ne s'y lit pas, l'annonce part avec
	 * l'e-mail du code, et l'e-mail de test reste, seule façon d'y voir l'e-mail avant l'envoi.
	 */
	public function testWithoutMailPackage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eCourse = $this->seed();

		// Hors de `build()`, qui juge le titre et le texte du formulaire : ce test pose ce que le réseau aurait écrit.
		CustomizeLib::create($this->getCustomize());

		$listInitial = \Package::getList();
		$list = $listInitial;
		unset($list['mail']);
		\Package::setList($list);

		try {

			$cShare = new \Collection(['members' => \learning\ShareLib::getForNetworkPanel($eCourse)]);

			[$title, , $html] = \learning\ShareLib::getTestMail($eCourse, $cShare);

			$this->assertEquals([NULL, NULL], $eCourse['mailTemplate'], 'aucun texte enregistré lu');
			$this->assertTrue($eCourse['targets'] >= 1, 'le lecteur reste compté');
			$this->assertEquals('[test] '.s("{value} vous propose une formation", $this->eStructureNetwork['name']), $title, 'le titre du code');
			$this->assertFalse(str_contains($html, 'Le texte du réseau'), 'sans le texte du réseau');

		} finally {
			\Package::setList($listInitial);
		}

	}

	private function getCustomize(): Customize {

		return new Customize([
			'structure' => $this->eStructureNetwork,
			'type' => \learning\Share::CUSTOMIZE_ANNOUNCE,
			'shop' => new \shop\Shop(),
			'subject' => 'Découvrez @formation',
			'template' => 'Le texte du réseau pour @formation.'
		]);

	}

}
?>
