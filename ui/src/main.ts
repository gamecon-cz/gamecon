import { initEnv } from "./env";
import { renderPages } from "./pages";
import { registerFlexSearchCs } from "./store/program/logic/flexSearch";
import { zapniPřepínačJazykaPodleAdresy } from "./utils/prepinacJazyka";


//         Spouštění
//         Developement
//          jak pracovat se zustand
/*            ! Pro vytvoření nového slice:
                - má svou složku
                - má svůj vlastní klíč ve store
                  například: type ExmampleSlice = { example: {......} }
                  - může editovat pouze hodnoty ve svém klíčí
                  - může 
*/
console.log("Preact starting ...");

initEnv();
registerFlexSearchCs();
// adresu mění Preact (den a filtry programu), přepínač jazyka v patičce se jí proto řídí až při použití
zapniPřepínačJazykaPodleAdresy();
renderPages();
