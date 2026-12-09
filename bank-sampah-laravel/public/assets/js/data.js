const SEED = {
  nasabah: [],
  kategori: [['Plastik',3000,'cup-straw'],['Kertas',2000,'newspaper'],['Logam',7000,'nut'],['Kaca',1000,'cup'],['Elektronik',10000,'cpu']]
    .map(([nama,harga,icon],i) => ({ id:i+1, nama, harga, icon })),
  trx: []
};
