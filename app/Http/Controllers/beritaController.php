<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Berita;
use Illuminate\Support\Facades\Http;

class beritaController extends Controller
{
    /**
     * URL feed utama Wordpress
     */
    private string $feedUrl = 'https://smkn1bawang.sch.id/feed/';

    /**
     * Menampilkan daftar berita terbaru
     */
    public function index(Request $request)
    {
        $keywoard = $request->keyword;
        $query =berita ::query();
        if ($keywoard) {
            $query->where('judul', 'like', '%'. $keywoard . '%')
                ->orWhere('deskripsi', 'like', '%$' . $keywoard . '%')
                ->orWhere('kategori', 'like', '%' . $keywoard . '%');
        }
        $beritas = $query->orderByDesc('tanggal_publish')
                         ->paginate(10)
                         ->withQuerystring();

        return view('berita.index', compact('beritas', 'keywoard'));
    }
/**
 * sinkronasi berita dari feed 
 */
public function sync()
{
    try {
        $response = Http::timeout(20)
            ->accept('application/rss+xml, application/xml, text/xml')
            ->get($this->feedUrl);
        
        if ($response->failed()) {
            return redirect()
                ->route('berita.index')
                ->with('error', 'Gagal mengambil data dari feed dari SMKN 1 BAWANG.');
        }
        
        $xmlstring = $response->body();
        
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlstring, 'SimpleXMLElement', LIBXML_NOCDATA);
        if (!$xml) {
            return redirect()
                ->route('berita.index')
                ->with('error', 'Gagal memparsing data dari feed SMKN 1 BAWANG.');
        }
        
        $jumlahtersimpan = 0;
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $item) {
                $title = isset($item->title) ? trim((string) $item->title) : null;
                $link = isset($item->link) ? trim((string) $item->link) : null;
                $description = isset($item->description) ? trim((string) $item->description) : null;
                $author = isset($item->children('dc', true)->creator) ? trim((string) $item->children('dc', true)->creator) : null;
                
                $kategory = null;
                if (isset($item->category)) {
                    $kategoriData = [];
                    foreach ($item->category as $cat) {
                        $kategoriData[] = trim((string) $cat);
                    }
                    $kategory = implode(', ', array_filter($kategoriData));
                }
                
                $tanggalpublish = null;
                if (isset($item->pubDate) && !empty($item->pubDate)) {
                    $timestamp = strtotime((string) $item->pubDate);
                    if ($timestamp !== false) {
                        $tanggalpublish = date('Y-m-d H:i:s', $timestamp);
                    }
                }
                
                if (!$title || !$link) {
                    continue;
                }
                
                $berita = Berita::updateOrCreate(
                    ['link' => $link],
                    [
                        'judul' => $title,
                        'deskripsi' => $description,
                        'author' => $author,
                        'kategori' => $kategory,
                        'tanggal_publish' => $tanggalpublish,
                    ]
                );
                
                    $jumlahtersimpan++;
                }
            }
        
        
        return redirect()
            ->route('berita.index')
            ->with('success', 'Sinkronasi Berhasil. total data diproses ' . $jumlahtersimpan . ' berita baru.');
    } catch (\Throwable $e) {
        return redirect()
            ->route('berita.index')
            ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
    }
}
/**
 * hapus semua berita
 */
public function truncate()
{
    berita::truncate();
    return redirect()
        ->route('berita.index')
        ->with('success', 'Semua berita berhasil dihapus.');

}
}