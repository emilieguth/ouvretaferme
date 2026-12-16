<?php
namespace user;

/**
 * La page de connexion renvoie à l'adresse où son hôte la sert (`base/user/page/log.p.php`), et www la sert à
 * `/user/log:form` quand aucun autre hôte ne répond pour le visiteur (`UserUi::getAccountUrl()`).
 *
 * L'adresse d'une requête est une constante que le lanceur fixe à la sienne : la page y voit donc toujours une autre
 * adresse que la sienne, et c'est le renvoi qui se lit ici, pas le formulaire. Celui-ci se lit sous un hôte qui sert
 * la connexion à l'adresse de la requête (`commercialisation/amap/test/WebsiteSpace.t.php`).
 *
 * Lancement : dev/test package=user file=LoginForm
 */
class LoginFormTest extends \Test {

	public function testWithoutHostTheVisitorIsSentToTheLoginOfWww(): void {

		$this->assertTrue(LIME_REQUEST_PATH !== '/user/log:form', 'le lanceur ne tourne pas à l\'adresse de la connexion, sinon le renvoi ne se lit pas : '.LIME_REQUEST_PATH);

		ConnectionLib::setOnline(new User());

		$action = $this->execute('user/log:form');

		$this->assertEquals(\RedirectAction::class, get_class($action), 'un visiteur anonyme est renvoyé');
		$this->assertEquals('/user/log:form'.LIME_REQUEST_ARGS, new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'vers la connexion de www, la requête suivant telle quelle');

	}

	private function execute(string $request): ?\Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $request), new \stdClass());
			return NULL;
		} catch(\Action $action) {
			return $action;
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
