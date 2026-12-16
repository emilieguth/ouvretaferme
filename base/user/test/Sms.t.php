<?php
namespace user;

/**
 * Le numéro qu'un SMS accepte et l'expéditeur posé par l'installation : aucun appel réseau.
 *
 * Lancement : dev/test package=user file=Sms
 */
class SmsTest extends \Test {

	public function testNormalize(): void {

		$cases = [
			'06 12 34 56 78' => '+33612345678',
			'07.12.34.56.78' => '+33712345678',
			'06-12-34-56-78' => '+33612345678',
			'+32 470 12 34 56' => '+32470123456',
			'+33612345678' => '+33612345678',
		];

		foreach($cases as $input => $expected) {
			$this->assertEquals($expected, SmsLib::normalize($input), $input);
		}

		foreach(['04 12 34 56 78', '0612345', '33612345678', '+3361234567890123', '+33612', 'zz', ''] as $phone) {
			$this->assertEquals(NULL, SmsLib::normalize($phone), '« '.$phone.' » ne reçoit pas de SMS');
		}

		$this->assertEquals(NULL, SmsLib::normalize(NULL));

	}

	public function testEnd(): void {

		$this->assertEquals('78', SmsLib::getEnd('06 12 34 56 78'));
		$this->assertEquals(NULL, SmsLib::getEnd('04 12 34 56 78'));
		$this->assertEquals(NULL, SmsLib::getEnd(NULL));

	}

	public function testWithoutASenderNothingLeaves(): void {

		$senderInitial = SmsLib::getSender();

		SmsLib::setSender(NULL);

		try {

			$this->assertFalse(SmsLib::isEnabled());

			try {
				SmsLib::send('+33612345678', 'zzTest');
				$this->fail('un SMS sans expéditeur ne lève pas');
			} catch(\Exception $exception) {
				$this->assertEquals('No SMS sender', $exception->getMessage());
			}

		} finally {
			SmsLib::setSender($senderInitial);
		}

	}

	public function testASenderTakesTheMessage(): void {

		$senderInitial = SmsLib::getSender();
		$sent = [];

		SmsLib::setSender(function(string $phone, string $message) use(&$sent): void {
			$sent[] = [$phone, $message];
		});

		try {
			SmsLib::send('+33612345678', 'zzTest');
		} finally {
			SmsLib::setSender($senderInitial);
		}

		$this->assertEquals([['+33612345678', 'zzTest']], $sent);

	}

}
?>
