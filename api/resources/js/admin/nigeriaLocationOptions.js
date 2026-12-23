import { allCountries } from 'country-region-data';

const nigeria = allCountries.find(([, countryCode]) => countryCode === 'NG');

export const NIGERIAN_STATES = (nigeria?.[2] || [])
    .map(([stateName]) => stateName)
    .sort((left, right) => left.localeCompare(right));

export const NIGERIAN_CITIES_BY_STATE = {
    Abia: ['Aba', 'Arochukwu', 'Ohafia', 'Umuahia'],
    'Abuja Federal Capital Territory': ['Abuja', 'Bwari', 'Gwagwalada', 'Kubwa', 'Kuje', 'Lugbe'],
    Adamawa: ['Jimeta', 'Mubi', 'Numan', 'Yola'],
    'Akwa Ibom': ['Eket', 'Ikot Ekpene', 'Oron', 'Uyo'],
    Anambra: ['Awka', 'Ekwulobia', 'Nnewi', 'Onitsha'],
    Bauchi: ['Azare', 'Bauchi', "Jama'are", 'Misau'],
    Bayelsa: ['Brass', 'Nembe', 'Ogbia', 'Yenagoa'],
    Benue: ['Gboko', 'Katsina-Ala', 'Makurdi', 'Otukpo'],
    Borno: ['Biu', 'Dikwa', 'Maiduguri', 'Monguno'],
    'Cross River': ['Calabar', 'Ikom', 'Ogoja', 'Ugep'],
    Delta: ['Asaba', 'Effurun', 'Sapele', 'Ughelli', 'Warri'],
    Ebonyi: ['Abakaliki', 'Afikpo', 'Onueke'],
    Edo: ['Auchi', 'Benin City', 'Ekpoma', 'Uromi'],
    Ekiti: ['Ado-Ekiti', 'Ijero-Ekiti', 'Ikere-Ekiti'],
    Enugu: ['Agbani', 'Enugu', 'Nsukka', 'Udi'],
    Gombe: ['Billiri', 'Gombe', 'Kaltungo', 'Kumo'],
    Imo: ['Okigwe', 'Orlu', 'Owerri'],
    Jigawa: ['Dutse', 'Gumel', 'Hadejia', 'Kazaure'],
    Kaduna: ['Kafanchan', 'Kaduna', 'Sabon Gari', 'Zaria'],
    Kano: ['Bichi', 'Gwarzo', 'Kano', 'Wudil'],
    Katsina: ['Daura', 'Funtua', 'Katsina', 'Malumfashi'],
    Kebbi: ['Argungu', 'Birnin Kebbi', 'Yauri', 'Zuru'],
    Kogi: ['Anyigba', 'Kabba', 'Lokoja', 'Okene'],
    Kwara: ['Ilorin', 'Jebba', 'Offa', 'Omu-Aran'],
    Lagos: ['Badagry', 'Epe', 'Ikeja', 'Ikorodu', 'Lagos Island', 'Lekki', 'Surulere'],
    Nasarawa: ['Akwanga', 'Karu', 'Keffi', 'Lafia', 'Nasarawa'],
    Niger: ['Bida', 'Kontagora', 'Minna', 'New Bussa', 'Suleja'],
    Ogun: ['Abeokuta', 'Ilaro', 'Ijebu-Ode', 'Ota', 'Sagamu'],
    Ondo: ['Akure', 'Ikare-Akoko', 'Ondo', 'Owo'],
    Osun: ['Ede', 'Ile-Ife', 'Ilesa', 'Osogbo'],
    Oyo: ['Ibadan', 'Ogbomosho', 'Oyo', 'Saki', 'Iseyin'],
    Plateau: ['Bukuru', 'Jos', 'Mangu', 'Pankshin', 'Shendam'],
    Rivers: ['Ahoada', 'Bonny', 'Eleme', 'Omoku', 'Port Harcourt'],
    Sokoto: ['Bodinga', 'Sokoto', 'Tambuwal', 'Wurno'],
    Taraba: ['Bali', 'Jalingo', 'Takum', 'Wukari'],
    Yobe: ['Damaturu', 'Gashua', 'Nguru', 'Potiskum'],
    Zamfara: ['Anka', 'Gusau', 'Kaura Namoda', 'Talata Mafara'],
};
