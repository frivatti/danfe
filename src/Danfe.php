<?php

namespace Frivatti\Danfe;

use Com\Tecnick\Barcode\Barcode;
use Dompdf\Dompdf;
use Dompdf\Options;
use InvalidArgumentException;

/**
 * DANFE retrato da NF-e no leiaute da NT 2026.010.
 *
 *     $pdf = (new Danfe($xml))->render();
 */
final class Danfe
{
    private const TEMPLATE = __DIR__.'/../resources/danfe.php';

    private const ESTILO = __DIR__.'/../resources/danfe.css';

    private ?string $logo = null;

    /** @var array<string, mixed> */
    private readonly array $nota;

    /** @throws InvalidArgumentException quando o XML não é de uma NF-e modelo 55 */
    public function __construct(string $xml)
    {
        $this->nota = (new LeitorXml)->ler($xml);
    }

    /** Logo do emitente (conteúdo de um PNG ou JPEG), impresso à esquerda do nome. */
    public function comLogo(string $imagem): self
    {
        $tipo = getimagesizefromstring($imagem)['mime'] ?? null;

        if (! in_array($tipo, ['image/png', 'image/jpeg'], true)) {
            throw new InvalidArgumentException('O logo precisa ser PNG ou JPEG.');
        }

        $this->logo = 'data:'.$tipo.';base64,'.base64_encode($imagem);

        return $this;
    }

    /** @return string o PDF */
    public function render(): string
    {
        $opcoes = new Options;
        $opcoes->setDefaultFont(Medidor::FONTE);
        $opcoes->setIsRemoteEnabled(false);
        $opcoes->setDpi(150);

        $dompdf = new Dompdf($opcoes);
        $nota = $this->nota;
        $folhas = (new Leiaute(new Medidor($dompdf->getFontMetrics())))->folhas($nota, [
            'codigoBarras' => $this->png('C128C', $nota['chave'], -3, -60),
            'codigoContingencia' => $nota['chaveContingencia'] === null ? null : $this->png('C128C', $nota['chaveContingencia'], -3, -60),
            'qrCode' => $nota['qrCode'] === null ? null : $this->png('QRCODE,M', $nota['qrCode'], -6, -6),
            'logo' => $this->logo,
        ]);

        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml($this->html($folhas, (string) file_get_contents(self::ESTILO)));
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** @param list<list<array<string, mixed>>> $folhas */
    private function html(array $folhas, string $estilo): string
    {
        ob_start();
        require self::TEMPLATE;

        return (string) ob_get_clean();
    }

    private function png(string $tipo, string $conteudo, int $largura, int $altura): string
    {
        $png = (new Barcode)
            ->getBarcodeObj($tipo, $conteudo, $largura, $altura, 'black', [0, 0, 0, 0])
            ->getPngData(false);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
