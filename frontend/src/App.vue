<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
const menu = ref(false), data = ref(null), msg = ref(''), tab = ref('File'), signup = ref(false), screen = ref(false), search = ref(''), printing = ref(null)
const API = import.meta.env.VITE_API_URL || 'http://localhost:8000/api'
async function api(path, method = 'GET', body) {
  const r = await fetch(`${API}/${path}`, { method, body: body && JSON.stringify(body),
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${sessionStorage.token || ''}` } })
  const j = await r.json()
  if (!r.ok) throw Object.assign(new Error((j.errors && Object.values(j.errors)[0]?.[0]) || j.message || 'Erreur inattendue'), { status: r.status })
  return j
}
const quit = async () => { try { await api('logout', 'POST') } catch {} sessionStorage.clear(); data.value = null; screen.value = false }
const load = async () => { if (!sessionStorage.token) return
  try { data.value = await api('data') } catch (e) { e.status === 401 ? quit() : msg.value = e.status ? e.message : 'Serveur injoignable : vérifiez que Laravel est lancé.' } }
let timer
onMounted(() => { load(); timer = setInterval(load, 5000) }); onUnmounted(() => clearInterval(timer))
async function run(path, method, body) {
  try { const r = await api(path, method, body); msg.value = ''; await load(); return r } catch (e) { msg.value = e.status ? e.message : 'Serveur injoignable : vérifiez que Laravel est lancé.' }
}
async function send(e, path) {
  const f = e.target, r = await run(path, 'POST', Object.fromEntries(new FormData(f)))
  if (!r) return
  f.reset()
  if (r.token) { sessionStorage.token = r.token; tab.value = 'File'; load() }
}
const user = computed(() => data.value?.user), admin = computed(() => user.value?.role === 'admin'), patient = computed(() => user.value?.role === 'patient')
const role = computed(() => user.value?.role), staff = computed(() => ['admin', 'medecin'].includes(role.value))
const tabs = computed(() => ({ admin: ['File', 'Tableau de bord', 'Bilan', 'Patients', 'Rendez-vous', 'Carnet', 'Factures', 'Pharmacie', 'Services', 'Alertes'], patient: ['File', 'Rendez-vous', 'Carnet', 'Factures', 'Pharmacie', 'Alertes'],
  caissier: ['Factures', 'Bilan', 'Patients', 'Alertes'], pharmacien: ['Pharmacie', 'Patients', 'Alertes'], medecin: ['Rendez-vous', 'Carnet', 'Patients', 'Alertes'] })[role.value] || [])
const active = computed(() => tabs.value.includes(tab.value) ? tab.value : tabs.value[0])
const no = id => 'P-' + String(id).padStart(4, '0')
const date = d => new Date(d).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' })
const groups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']
const pick = computed(() => ['user_id', 'Patient', data.value.patients.map(p => [p.id, `${p.name} (${no(p.id)})`])])
const doctor = computed(() => ['doctor_id', 'Médecin', [['', 'Non précisé'], ...data.value.services.flatMap(s => s.doctors.map(d => [d.id, `Dr ${d.name} (${s.name})`]))]])
const blood = ['blood_group', 'Groupe sanguin', [['', 'Inconnu'], ...groups.map(g => [g, g])]]
const identity = [['name', 'Nom complet'], ['email', 'Email', 'email'], ['password', 'Mot de passe', 'password'], ['phone', 'Téléphone'], blood]
const forms = computed(() => {
  if (!data.value) return [signup.value ? ['register', 'Créer mon carnet', identity] : ['login', 'Se connecter', identity.slice(1, 3)]]
  const a = active.value, s = data.value.services
  if (a === 'File' && admin.value) return [['tickets', 'Ajouter à la file', [pick.value]]]
  if (a === 'Rendez-vous' && patient.value) return [['appointments', 'Demander ce rendez-vous', [['date', 'Date et heure', 'datetime-local'], ['reason', 'Motif'], doctor.value]]]
  if (a === 'Rendez-vous' && staff.value) return [['appointments', 'Fixer un rendez-vous', [pick.value, ['date', 'Date et heure', 'datetime-local'], ['reason', 'Motif'], ...(admin.value ? [doctor.value] : [])]]]
  if (a === 'Pharmacie' && ['admin', 'pharmacien'].includes(role.value)) return [['products', 'Nouveau produit', [['name', 'Nom'], ['price', 'Prix (FCFA)', 'number'], ['stock', 'Stock initial', 'number'], ['threshold', 'Seuil d’alerte', 'number'], ['expires_at', 'Péremption (facultatif)', 'date']]],
    ['dispense', 'Délivrer au patient', [['product_id', 'Produit', data.value.products.map(p => [p.id, `${p.name} (${p.stock})`])], pick.value, ['quantity', 'Quantité', 'number']]]]
  if (a === 'Carnet' && staff.value) return [['records', 'Ajouter au carnet', [pick.value, ['note', 'Diagnostic'], ['prescription', 'Ordonnance (facultatif)'], doctor.value]]]
  if (a === 'Factures' && !patient.value) return [['invoices', 'Créer la facture', [pick.value, ['label', 'Prestation'], ['amount', 'Montant (FCFA)', 'number']]]]
  if (a === 'Patients' && admin.value) return [['accounts', 'Créer le compte', [...identity, ['role', 'Type de compte', [['patient', 'Patient'], ['caissier', 'Caissier'], ['admin', 'Administrateur'], ['pharmacien', 'Pharmacien'], ['medecin', 'Médecin']]]]]]
  if (a === 'Services') return [['services', 'Ajouter le service', [['name', 'Nom du service']]], ['doctors', 'Ajouter le médecin', [['name', 'Nom du médecin'], ['service_id', 'Service', s.map(x => [x.id, x.name])]]]]
  return []
})
const rows = computed(() => {
  const d = data.value, a = active.value
  if (a === 'Rendez-vous') return d.appointments
  if (a === 'Carnet') return d.records
  if (a === 'Factures') return d.invoices
  return []
})
const found = computed(() => data.value.patients.filter(p => `${p.name} ${no(p.id)} ${p.blood_group || ''}`.toLowerCase().includes(search.value.toLowerCase())))
const total = paid => data.value.invoices.filter(f => !!f.paid_at === paid).reduce((s, f) => s + Number(f.amount), 0).toLocaleString('fr-FR') + ' FCFA'
const stats = computed(() => { const d = data.value; return [['En attente', d.queue.length], ['Urgences', d.queue.filter(t => t.urgent).length], ['Marqués absents', d.marked.length], ['Patients inscrits', d.patients.length],
  ['Rendez-vous à confirmer', d.appointments.filter(x => x.status === 'demandé').length], ['Recettes', total(true)], ['À encaisser', total(false)], ...groups.map(g => [`Groupe ${g}`, d.patients.filter(p => p.blood_group === g).length])] })
const say = n => { speechSynthesis.cancel(); const u = new SpeechSynthesisUtterance(`Patient numéro ${n}, veuillez vous présenter.`); u.lang = 'fr-FR'; speechSynthesis.speak(u) }
async function callNext() { const r = await run('tickets/next', 'POST'); if (r) say(r.user_id) }
const unread = computed(() => data.value?.alerts.filter(a => !a.read_at).length || 0)
watch(active, a => { if (a === 'Alertes' && unread.value) run('alerts/read', 'POST') })
const restock = p => { const q = parseInt(prompt(`Quantité à ajouter pour ${p.name} ?`)); if (q > 0) run(`products/${p.id}/restock`, 'POST', { quantity: q }) }
const fcfa = n => Number(n || 0).toLocaleString('fr-FR') + ' FCFA'
const patch = (path, body) => run(path, 'PATCH', body)
const pay = (f, m) => confirm(`Payer par ${m} (simulation) ?`) && patch(`invoices/${f.id}/pay`, { method: m })
const print = async id => { printing.value = id; await nextTick(); window.print() }
</script>

<template>
  <header v-if="data && !screen"><strong>Sainte-Lumière</strong>
    <button class="burger" :aria-expanded="menu" aria-label="Menu" @click="menu = !menu">{{ menu ? '✕' : '☰' }}</button>
    <nav :class="{ open: menu }"><button v-for="t in tabs" :key="t" :aria-current="t === active" @click="tab = t; menu = false">{{ t }}<sup v-if="t === 'Alertes' && unread"> {{ unread }}</sup></button>
      <button class="quit" @click="quit">Quitter</button></nav>
    <button class="out" @click="quit">Quitter</button></header>
  <main v-if="screen" class="screen"><h1>Clinique Sainte-Lumière</h1><p>Patient appelé</p><b>{{ data.current ? no(data.current.user_id) : 'Patientez' }}</b>
    <div class="actions"><button @click="callNext">Appeler le suivant</button><button v-if="data.current" @click="say(data.current.user_id)">Répéter l’annonce</button><button @click="screen = false">Fermer</button></div></main>
  <main v-else :class="{ auth: !data }">
    <h1>{{ !data ? 'Clinique Sainte-Lumière' : active === 'File' ? 'File d’attente' : active }}</h1>
    <p v-if="!data" class="lead">Prenez votre ticket, suivez votre tour et gérez vos soins.</p>
    <p v-if="patient">{{ user.name }}, carnet {{ no(user.id) }}, groupe {{ user.blood_group || 'inconnu' }}</p>
    <p v-if="msg" role="alert">{{ msg }}</p>
    <template v-if="data && active === 'File'">
      <div class="board"><span>{{ patient ? (data.current?.user_id === user.id ? 'C’est votre tour' : data.position ? 'Votre position' : 'Vous n’êtes pas dans la file') : 'Patient appelé' }}</span>
        <b>{{ patient ? data.position : data.current ? no(data.current.user_id) : 'Aucun' }}</b></div>
      <button v-if="patient && !data.position" @click="run('tickets', 'POST')">Prendre un ticket</button>
      <button v-if="patient && data.position" class="ghost" @click="confirm('Quitter la file d’attente ?') && run('tickets/mine', 'DELETE')">Quitter la file</button>
      <div v-if="admin" class="actions"><button @click="callNext">Appeler le suivant</button>
        <button v-if="data.current" class="ghost" @click="patch(`tickets/${data.current.id}`, { action: 'absent' })">Signaler absent</button>
        <button class="ghost" @click="screen = true">Ouvrir l’écran d’appel</button></div>
    </template>
    <form v-for="[path, label, fields] in forms" :key="path" @submit.prevent="send($event, path)">
      <label v-for="[name, text, type] in fields" :key="name">{{ text }}
        <select v-if="Array.isArray(type)" :name="name"><option v-for="[v, t] in type" :key="v" :value="v">{{ t }}</option></select>
        <input v-else :name="name" :type="type || 'text'" :required="!['phone', 'prescription', 'expires_at'].includes(name)"></label>
      <button>{{ label }}</button></form>
    <button v-if="!data" class="link" @click="signup = !signup">{{ signup ? 'J’ai déjà un compte' : 'Créer un compte patient' }}</button>
    <template v-if="data">
      <template v-if="active === 'File' && admin">
        <article v-for="(t, i) in data.queue" :key="t.id" :class="{ urgent: t.urgent }"><em>{{ i + 1 }}</em><b>{{ t.user.name }}</b><span>{{ t.urgent ? 'Urgence' : '' }} {{ t.missed ? `${t.missed} absence(s)` : '' }}</span>
          <button class="ghost" @click="patch(`tickets/${t.id}`, { action: 'urgent' })">{{ t.urgent ? 'Retirer l’urgence' : 'Passer en urgence' }}</button></article>
        <h2 v-if="data.marked.length">Marqués après 3 absences</h2>
        <article v-for="t in data.marked" :key="t.id"><b>{{ t.user.name }}</b><button class="ghost" @click="patch(`tickets/${t.id}`, { action: 'reintegrer' })">Réintégrer</button></article>
      </template>
      <div v-if="active === 'Tableau de bord'" class="stats"><article v-for="[t, v] in stats" :key="t"><span>{{ t }}</span><strong>{{ v }}</strong></article></div>
      <template v-if="active === 'Patients'"><label>Rechercher<input v-model="search"></label>
        <article v-for="p in found" :key="p.id"><b>{{ p.name }}</b><span>{{ no(p.id) }}</span><span>{{ p.phone || p.email }}</span><span>Groupe {{ p.blood_group || 'inconnu' }}</span></article></template>
      <template v-if="active === 'Services'"><section v-for="s in data.services" :key="s.id"><h2>{{ s.name }}</h2>
        <article v-for="d in s.doctors" :key="d.id"><b>Dr {{ d.name }}</b><button class="ghost" @click="run(`doctors/${d.id}`, 'DELETE')">Retirer</button></article></section></template>
      <template v-if="active === 'Alertes'"><article v-for="a in data.alerts" :key="a.id" :class="{ urgent: !a.read_at }"><span>{{ a.text }}</span><small>{{ date(a.created_at) }}</small></article><p v-if="!data.alerts.length">Aucune alerte.</p></template>
      <template v-if="active === 'Pharmacie'">
        <article v-for="p in data.stockAlerts" :key="'s' + p.id" class="urgent"><b>Alerte : {{ p.name }}</b><span>Stock {{ p.stock }} (seuil {{ p.threshold }})</span><span v-if="p.expires_at">Péremption {{ p.expires_at.slice(0, 10) }}</span></article>
        <article v-for="p in data.products" :key="p.id"><b>{{ p.name }}</b><b>{{ fcfa(p.price) }}</b><span v-if="p.stock === undefined">{{ p.available ? 'Disponible' : 'Indisponible' }}</span>
          <template v-else><span>Stock : {{ p.stock }}</span><button class="ghost" @click="restock(p)">Réapprovisionner</button></template></article></template>
      <template v-if="active === 'Bilan'"><div :class="{ receipt: printing === 'bilan' }"><div class="stats"><article><span>Encaissé aujourd’hui</span><strong>{{ fcfa(data.report.today) }}</strong></article><article><span>Reste à encaisser</span><strong>{{ fcfa(data.report.unpaid) }}</strong></article></div>
        <h2>Par moyen de paiement</h2><article v-for="(v, k) in data.report.methods" :key="k"><b>{{ k }}</b><b>{{ fcfa(v) }}</b></article>
        <h2>Derniers jours</h2><article v-for="(v, k) in data.report.days" :key="k"><b>{{ k }}</b><b>{{ fcfa(v) }}</b></article></div><button class="ghost" @click="print('bilan')">Imprimer le bilan</button></template>
      <p v-if="!rows.length && ['Rendez-vous', 'Carnet', 'Factures'].includes(active)">Aucune donnée pour le moment.</p>
      <article v-for="x in rows" :key="active + x.id" :class="{ receipt: printing === x.id }"><b>{{ x.user.name }} ({{ no(x.user_id) }})</b>
        <template v-if="active === 'Rendez-vous'"><span>{{ date(x.date) }} : {{ x.reason }}<template v-if="x.doctor">, Dr {{ x.doctor.name }}</template></span><span>{{ x.status }}</span>
          <button v-if="staff && x.status === 'demandé'" class="ghost" @click="patch(`appointments/${x.id}`, { status: 'confirmé' })">Confirmer</button>
          <button v-if="x.status !== 'annulé'" class="ghost" @click="patch(`appointments/${x.id}`, { status: 'annulé' })">Annuler</button></template>
        <template v-else-if="active === 'Carnet'"><span>Diagnostic : {{ x.note }}</span><span v-if="x.prescription">Ordonnance : {{ x.prescription }}</span><span v-if="x.doctor">Dr {{ x.doctor.name }}</span><small>{{ date(x.created_at) }}</small><button class="ghost" @click="print(x.id)">Imprimer</button></template>
        <template v-else><span>Facture n° {{ x.id }} : {{ x.label }}</span><b>{{ x.amount.toLocaleString('fr-FR') }} FCFA</b><span>{{ x.paid_at ? `Payée (${x.method})` : 'À payer' }}</span>
          <template v-if="!x.paid_at"><button v-for="m in patient ? ['MTN MoMo', 'Moov Money'] : ['MTN MoMo', 'Moov Money', 'Espèces']" :key="m" @click="pay(x, m)">{{ m }}</button></template>
          <button class="ghost" @click="print(x.id)">Imprimer</button></template>
      </article>
    </template>
  </main>
</template>
