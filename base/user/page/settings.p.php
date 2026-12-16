<?php
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		$data->eUserOnline['canUpdate'] = user\SignUpLib::canUpdate($data->eUserOnline);

	})
	->get('updateUser', function($data) {

		if(\user\UserSetting::$accountOpen === FALSE) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	})
	->get('updateEmail', function($data) {

		if($data->eUserOnline['canUpdate']['email'] === FALSE) {
			throw new NotExpectedAction('Can\'t update email');
		}

		throw new ViewAction($data);

	})
	->get('updatePassword', function($data) {

		if($data->eUserOnline['canUpdate']['password'] === FALSE) {
			throw new NotExpectedAction();
		}

		throw new ViewAction($data);

	})
	->get('sessions', function($data) {

		\user\UserSessionLib::checkHolder();

		$data->cSession = \user\UserSessionLib::getSessions($data->eUserOnline);
		$data->cUserAuto = \user\UserSessionLib::getDevices($data->eUserOnline);

		throw new ViewAction($data);

	})
	->post('doCloseSession', function($data) {

		\user\UserSessionLib::checkHolder();

		$fw = new FailWatch();

		\user\UserSessionLib::closeSession($data->eUserOnline, POST('handle'));

		$fw->validate();

		throw new ReloadLayerAction('user', 'Session::closed');

	})
	->post('doForgetDevice', function($data) {

		\user\UserSessionLib::checkHolder();

		$fw = new FailWatch();

		\user\UserSessionLib::forgetDevice($data->eUserOnline, POST('id', 'int'));

		$fw->validate();

		throw new ReloadLayerAction('user', 'Session::forgotten');

	})
	->post('doCloseElsewhere', function($data) {

		\user\UserSessionLib::checkHolder();

		\user\UserSessionLib::closeElsewhere($data->eUserOnline);

		throw new ReloadLayerAction('user', 'Session::closedElsewhere');

	})
	->get('dropAccount', function($data) {

		if($data->eUserOnline['canUpdate']['drop'] === FALSE) {
			throw new NotExpectedAction();
		}

		$data->eMailCode = \user\DropLib::getCloseCode($data->eUserOnline);

		$data->eUserOnline['cStructureOpen'] = \hr\PresenceLib::getStructuresOpenByUser($data->eUserOnline);

		throw new ViewAction($data);

	});

new \user\UserPage()
	->getElement(function() {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		return \user\ConnectionLib::getOnline();

	})
	->doUpdateProperties('doUpdateRole', fn() => [POST('property', ['roleProducer', 'roleConsultant', 'roleTeacher'], fn() => throw new NotExpectedAction())], fn($data) => throw new ReloadAction())
	->doUpdateProperties('doUpdateNav', ['nav'], fn($data) => throw new ViewAction($data), addValidate: ['acceptUpdateNav']);
?>
