<?php

namespace Database\Seeders;

use App\Models\Kategori;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Kategori::count() === 0) {
            foreach ([['Plastik', 3000, 'cup-straw'], ['Kertas', 2000, 'newspaper'], ['Logam', 7000, 'nut'], ['Kaca', 1000, 'cup'], ['Elektronik', 10000, 'cpu']] as $i => [$nama, $harga, $icon]) {
                Kategori::create(['id' => $i + 1, 'nama' => $nama, 'harga' => $harga, 'icon' => $icon]);
            }
        }
    }
}
