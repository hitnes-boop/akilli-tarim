<?php
// Python'un nerede olduğunu bulur (yalnızca "Uydu verisini güncelle" düğmesi için gerekir).
// Neden gerekli: WAMP'ın Apache servisi başka bir Windows hesabıyla çalışır ve sizin kullanıcı
// PATH'inizdeki Python'u göremeyebilir. Bu yüzden bilinen kurulum klasörlerine de bakılır.
// Python başka bir yerdeyse Windows ortam değişkeni PYTHON'a tam yolunu yazabilirsiniz.
declare(strict_types=1);

// Döner: çalıştırılabilir komut ("python", "py" ya da tam yol); bulunamazsa null
function python_bul(): ?string
{
    static $bulunan = false;
    if ($bulunan !== false) return $bulunan;

    $adaylar = [];
    if (getenv('PYTHON')) $adaylar[] = (string) getenv('PYTHON');
    $adaylar[] = 'python';
    $adaylar[] = 'py';
    foreach (['C:/Users/*/AppData/Local/Programs/Python/Python3*/python.exe',
              'C:/Python3*/python.exe',
              'C:/Program Files/Python3*/python.exe'] as $desen) {
        $dosyalar = glob($desen) ?: [];
        rsort($dosyalar);                         // en yeni sürüm önce
        $adaylar = array_merge($adaylar, $dosyalar);
    }
    foreach ($adaylar as $aday) {
        // Adaylar sabit listeden ve ortam değişkeninden gelir, kullanıcı girdisinden değil
        $cikti = @shell_exec('"' . $aday . '" --version 2>&1');
        if (is_string($cikti) && str_contains($cikti, 'Python 3')) return $bulunan = $aday;
    }
    return $bulunan = null;
}
