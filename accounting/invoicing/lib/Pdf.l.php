<?php
namespace invoicing;

class PdfLib extends PdfCrud {

	public static function getContentByInvoicing(Invoicing $eInvoicing): ?string {

		PdfContent::model()
			->select('hash')
			->get($eInvoicing['content']);

		return self::getContentByPdf($eInvoicing['content']);

	}

	public static function getContentByPdf(PdfContent $ePdfContent): ?string {

		$path = \storage\DriverLib::directory().'/'.new \media\InvoicingPdfUi()->getBasenameByHash($ePdfContent['hash']);

		if(is_file($path) === FALSE) {
			return NULL;
		}

		return file_get_contents($path);

	}

	public static function generateDocument($content): PdfContent {

		$ePdfContent = new PdfContent();
		PdfContent::model()->insert($ePdfContent);

		$hash = NULL;
		new \media\InvoicingPdfLib()->send($ePdfContent, $hash, $content, 'pdf');

		return $ePdfContent;

	}

	public static function build($url, ?string $filename = NULL): string {

		$lock = 'pdf-'.$url;

		return \Cache::redis()->lock(
			$lock,
			function() use($filename, $url, $lock) {

				try {

					$file = tempnam('/tmp', 'pdf-').'.pdf';

					$url = \Lime::signRemote('invoicing', $url);

					\main\PdfLib::execute([
						'url' => \Lime::getUrl().$url,
						'destination' => $file,
						'filename' => $filename,
					]);

					$content = file_get_contents($file);

					unlink($file);

					return $content;

				} finally {
					\Cache::redis()->delete($lock);
				}

			},
			fn() => throw new \FailAction('invoicing\Pdf::fileLocked'),
			\main\MainSetting::PDF_LOCK_TIMEOUT
		);

	}

	public static function generate(Invoicing $e): void {

		if(Invoicing::model()
			->whereGeneration('IN', [Invoicing::NOW, Invoicing::WAITING])
			->update($e, [
				'generation' => Invoicing::PROCESSING,
				'generationAt' => \Clock::datetime()
			]) === 0) {
			return;
		}

		$ePdfContent = self::generateDocument(self::build(\structure\StructureUi::urlConnected('/invoicing/pdf:get').'&id='.$e['id']));
		Invoicing::model()->beginTransaction();

			$e['content'] = $ePdfContent;
			$e['generation'] = Invoicing::SUCCESS;
			$e['generationAt'] = new \Sql('NOW()');

			self::update($e, ['content', 'generation', 'generationAt']);

		Invoicing::model()->commit();

	}
}
?>
