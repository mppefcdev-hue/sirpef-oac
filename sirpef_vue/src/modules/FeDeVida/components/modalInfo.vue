<script lang="ts" setup>
import convertDateISO from '@/utils/convertDateISO';
import { onMounted, onUnmounted } from 'vue';
import useModalInfo from '../composables/useModalInfo';
import CardHistory from './cardHistory.vue';
import { useRoute, useRouter } from 'vue-router';
import { computed, nextTick, ref } from 'vue';
import MemoPreview from '../../Memos/components/MemoPreview.vue';
import PuntoPreview from './PuntoPreview.vue';
import { generateMemoPdf } from '../../Memos/services/PdfService';

const {
    caseData,
    store,
    showTypes,
    showHistory,
    formStatus,
    status,
    getStatus,
    getInfo,
    createPunto,
    sendToCheck,
    changeStatus,
    editPunto,
    canEditPuntoCuenta
} = useModalInfo()


const props = defineProps<{
    casePersona_id: any
}>()

const $emit = defineEmits(['close'])

const route = useRoute()
const router = useRouter()
const memoToPrint = ref(null);
const puntoToPrint = ref(null);

const tienePuntoCuenta = computed(() => !!caseData.value?.punto_cuenta);

const hidden = (e?: PointerEvent) => {
    if(route.name == 'case-fedevida') router.back()

    const target = e.target as HTMLElement
    if (e && target.tagName === "P") {
        $emit('close')
    }
}


const openModalStatus = async () => {
    getStatus()
    showTypes.value = true
}


onMounted(() => {

    if (props.casePersona_id || route.params.casePersona_id) {
        getInfo(props.casePersona_id || route.params.casePersona_id)
    }
    document.body.style.overflow = 'hidden'
})

onUnmounted(() => {
    document.body.style.overflow = 'auto'
})

const openRecaudo = (reca: any) => {
    window.open(reca.path, '_blank', 'noopener, noreferrer');
}

const viewPuntoPdf = () => {
    if (caseData.value?.punto_cuenta?.id) {
        window.open(`${import.meta.env.VITE_APP_API_URL}/api/oac/punto-cuenta/pdf/${caseData.value.punto_cuenta.id}`, '_blank');
    }
};


const viewMemo = async () => {
    if (caseData.value?.punto_cuenta?.id) {
        puntoToPrint.value = {
            ...caseData.value.punto_cuenta,
            descripcion: caseData.value.descripcion,
            created_at: caseData.value.fecha_registro
        };
        await nextTick();
        await generateMemoPdf('punto-printable-hidden');
    }
};


const formatCurrency = (value: any) => {
    if (value === undefined || value === null || value === '') return '0,00';
    const number = typeof value === 'string' ? parseFloat(value) : value;
    if (isNaN(number)) return '0,00';
    return number.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

const createMemoFromPDC = async () => {
    if (!tienePuntoCuenta.value) return;

    const memo = caseData.value?.punto_cuenta?.memorandum;
    if (memo?.id) {
        const providers = memo.proveedores || [];
        const total = providers.reduce((acc, curr) => acc + (parseFloat(curr.monto) || 0), 0);

        memoToPrint.value = {
            ...memo,
            para_nombre: memo.para,
            para_cargo: 'Directora General (E) de la Oficina de Gestión Administrativa',
            de_nombre: memo.de,
            de_cargo: 'Director General (E) de la Oficina de Atención al Ciudadano',
            motivo: memo.cuerpo,
            tabla: {
                pto_cta: `${caseData.value.punto_cuenta.numero_punto}`,
                fecha: memo.fecha,
                solicitante: caseData.value.persona.nombre_completo,
                cedula: caseData.value.persona.cedula,
                monto: total,
                total: total,
                proveedores: providers.map(p => ({
                    nombre: p.nombre,
                    monto: p.pivot?.monto_relacionado || p.monto || 0,
                    cedula_rif: p.rif,
                    banco: p.banco || '',
                    numero_cuenta: p.numero_cuenta || ''
                }))
            },
            cuerpo_final: 'Agradeciendo la receptividad que tenga a bien dispensar a la presente, en girar la instrucción correspondiente a fin de realizar el trámite de orden de pago, quedo de usted.',
            resolucion: 'Resolución N° 006-2024 publicada en la Gaceta Oficial de la República Bolivariana de Venezuela N° 42.958 ambos de fecha 06 de septiembre de 2024',
        };

        await nextTick();
        await generateMemoPdf('memo-printable-hidden');
    } else if (caseData.value?.punto_cuenta?.numero_punto) {
        router.push({
            path: '/oac/memos/form',
            query: { numero: caseData.value.punto_cuenta.numero_punto }
        });
    }
};


const handleEdit = () => {
    const ministerioId = store?.authUser?.ministerio_id;
    if (ministerioId == 19 || ministerioId == 28) {
        router.push({ name: 'CasesAdminForm', query: { id: props.casePersona_id || route.params.casePersona_id } });
    } else {
        router.push({ name: 'fedevidaPresencial', params: { id: props.casePersona_id || route.params.casePersona_id } });
    }
}

</script>

<template>
    <section
        class="fixed inset-0 flex justify-center overflow-hidden items-center z-[200] cursor-pointer md:rounded-2xl"
        @click="hidden">

        <CardHistory :idRegister="caseData.registro_id" v-if="showHistory" @close="showHistory = false" @click.stop />

        <article class="!fixed !inset-0 bg-black bg-opacity-50 flex items-center justify-center h-screen z-50"
            v-if="showTypes" @click="showTypes = false">
            <div @click.stop
                class="bg-white cursor-default rounded-lg shadow-xl p-6 w-full max-w-sm mx-auto transform transition-all modal-enter-from modal-leave-to">
                <h2 class="text-2xl font-bold mb-4 text-gray-800">Realizar Cambio</h2>

                <div class="mb-4">
                    <label for="opcion" class="block text-gray-700 text-sm font-bold mb-2">Selecciona una
                        opción:</label>
                    <select id="opcion" name="opcion" v-model="formStatus.status"
                        class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                        <option value="">Seleccionar</option>
                        <option value="En Tramite">En Tramite</option>
                        <option value="Orientado">Orientado</option>
                        <option value="Resultado Directo">Resultado Directo</option>
                        <option value="Remitido a Otro">Remitido a Otro</option>
                        <option value="Cerrado">Cerrado</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label for="opcion" class="block text-gray-700 text-sm font-bold mb-2">Selecciona una opción
                        (status):</label>
                    <select id="opcion2" name="opcion2" v-model="formStatus.status2" v-if="status.length > 0"
                        class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                        <option value="">Seleccionar</option>
                        <option :value="statu.id" v-for="statu in status">{{ statu.nombre_estatus }}</option>
                    </select>
                </div>

                <div class="mb-6">
                    <label for="observacion" class="block text-gray-700 text-sm font-bold mb-2">Observación:</label>
                    <textarea id="observacion" name="observacion" rows="4" v-model="formStatus.observacion"
                        class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline resize-none"
                        placeholder="Escribe tus observaciones aquí..."></textarea>
                </div>

                <div class="flex justify-end space-x-4">
                    <button id="closeModalBtn" @click="showTypes = false"
                        class="bg-gray-300 hover:bg-gray-400 text-gray-800 font-bold py-2 px-4 rounded">
                        Cancelar
                    </button>
                    <button class="bg-[#030C41] hover:bg-[#1F52C7] text-white font-bold py-2 px-4 rounded"
                        @click="changeStatus">
                        Cambiar
                    </button>
                </div>
            </div>
        </article>

        <article id="image"
            class="h-screen block relative overflow-auto justify-between gap-10 shadow col-span-2 fadeout bg-[#061E42] w-full cursor-default md:overflow-hidden xl:flex">

            <p class="absolute right-8 top-32 text-black md:text-white font-semibold text-xl z-[300] cursor-pointer transition-all md:top-4 hover:scale-105"
                @click="$emit('close')">X</p>

            <aside
                class="w-full py-10 relative mb-28 bg-[#fafafa] md:p-5 overflow-auto shadow-xl md:h-full md:py-0 xl:w-[40%]">

                <div class="">

                    <div class="px-4 flex items-center justify-between py-5 sm:px-6">
                        <div class="flex gap-4 justify-center">
                            <h3 class="text-lg leading-6 font-medium text-gray-900">Ficha del caso</h3>
                            <button
                                @click="handleEdit">
                                <font-awesome-icon icon="pen-to-square" />
                            </button>
                            <button @click="showHistory = true">
                                <font-awesome-icon icon="timeline" />
                            </button>
                        </div>

                        <div class="flex items-center justify-between font-bold gap-2"
                            :class="`${caseData?.voto == true ? 'text-green-600' : caseData?.voto == false ? 'text-red-600' : 'text-orange-600'}`">
                            Caso {{ caseData?.voto == true ? 'Atendido' : caseData?.voto == false ? 'por revisar' : 'En tramite' }}
                            <div class="h-5 w-5 rounded-full flex justify-center items-center animation-pulse"
                                :class="`${caseData?.voto == true ? 'bg-green-600' : caseData?.voto == false ? 'bg-red-600' : 'bg-orange-600'}`"
                                :style="`--pulse-color: ${caseData?.voto == true ? '#16a34a79' : caseData?.voto === false ? '#dc262694' : '#d4640891'}`">
                            </div>
                        </div>
                    </div>
                    <div class="border-t border-gray-200 px-4 py-5 sm:p-0">
                        <dl class="sm:divide-y sm:divide-gray-200">
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="address-card" />
                                    <p>Cedula</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ caseData?.persona?.cedula || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="id-card-clip" />
                                    <p>Nombre Completo</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ caseData?.persona?.nombre_completo }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="venus-mars" />
                                    <p>Genéro</p>
                                </dt>
                                <dd
                                    class="mt-1 text-sm text-gray-900 font-bold flex items-center justify-left gap-5 sm:mt-0">
                                    <p>{{ caseData?.persona?.genero }}</p>
                                    <font-awesome-icon title="Femenino" v-if="caseData?.persona?.genero == 'Femenino'"
                                        class="text-pink-600 scale-[1.6]" icon="venus" />
                                    <font-awesome-icon title="Masculino"
                                        v-else-if="caseData?.persona?.genero == 'Masculino'"
                                        class="text-blue-500 scale-[1.6]" icon="mars" />
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="cake-candles" />
                                    <p>Fecha de Nacimiento</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ convertDateISO(caseData?.persona?.fecha_nacimiento) || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon icon="phone" class="scale-[1.3]" />
                                    <p>Celular</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ caseData?.persona?.telefono || 'Sin información' }}
                                </dd>
                            </div>

                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon icon="globe" class="scale-[1.3]" />
                                    <p>Dirección</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ `${caseData?.persona?.estado?.nombre || 'Sin información'} -
                                    ${caseData?.persona?.municipio?.nombre || 'Sin información'} -
                                    ${caseData?.persona?.parroquia?.nombre || 'Sin información'}` || 'Sin información'
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="px-4 py-5 text-center sm:px-6">
                        <h3 class="text-lg leading-6 font-medium text-gray-900">
                            Información del caso
                        </h3>
                    </div>

                    <div class="border-t border-gray-200 px-4 py-5 sm:p-0">
                        <dl class="sm:divide-y sm:divide-gray-200">
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="file-signature" />
                                    <p>Orden de Pago</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ caseData.nro_orden_pago || caseData.orden_pago || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="calendar-days" />
                                    <p>Fecha Orden de Pago</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ convertDateISO(caseData.fecha_orden_pago) || caseData.fecha_orden_pago || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="user" />
                                    <p>Beneficiario</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ caseData.beneficiario || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="stethoscope" />
                                    <p>Diagnóstico</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0 break-words">
                                    {{ caseData.diagnostico || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="dollar-sign" />
                                    <p>Monto</p>
                                </dt>
                                <dd class="mt-1 text-sm text-green-700 font-bold sm:mt-0">
                                    {{ formatCurrency(caseData.monto) }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="receipt" />
                                    <p>Factura</p>
                                </dt>
                                <dd class="mt-1 text-sm font-bold sm:mt-0">
                                    <span v-if="caseData.nro_factura" class="text-green-600">
                                        Sí ({{ caseData.nro_factura }})
                                    </span>
                                    <span v-else class="text-red-600">
                                        No
                                    </span>
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="scale-unbalanced-flip" />
                                    <p>Saldo Deudor</p>
                                </dt>
                                <dd class="mt-1 text-sm text-red-600 font-bold sm:mt-0">
                                    {{ formatCurrency( caseData.saldo_deudor ) }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="info-circle" />
                                    <p>Estatus</p>
                                </dt>
                                <dd class="mt-1 text-sm font-bold sm:mt-0">
                                    <span :class="(caseData.estatus_pago_id === 1 || caseData.estatus_pago?.id === 1 || caseData.estatus?.id === 1) ? 'text-green-600' : 'text-orange-500'">
                                        {{ caseData.estatus_pago?.nombre || caseData.estatus?.nombre || caseData.estatus_caso || "Desconocido" }}
                                    </span>
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 my-5 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="file-lines" />
                                    <p>Descripción</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 sm:mt-0">
                                    {{ caseData.descripcion || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="book" />
                                    <p>Punto de cuenta</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ caseData?.punto_cuenta?.numero_punto || caseData?.nro_punto_cuenta || 'Sin información' }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="border-t border-gray-200 px-4 py-5  sm:p-0" v-if="caseData?.proveedores?.length > 0">
                        <dl class="sm:divide-y sm:divide-gray-200" v-for="prov in caseData?.proveedores">
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="genderless" />
                                    <p>Provedor</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ prov.nombre || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="address-card" />
                                    <p>RIF / C.I.</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ prov.cedula_rif || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="dollar-sign" />
                                    <p>Monto</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ prov.monto || 'Sin información' }}
                                </dd>
                            </div>
                            <div class="py-3 sm:py-5 sm:grid sm:grid-cols-2 sm:gap-4 sm:px-6">
                                <dt class="text-sm font-medium text-gray-800 flex items-center justify-left gap-5">
                                    <font-awesome-icon class="scale-[1.3]" icon="phone" />
                                    <p>Teléfono Proveedor</p>
                                </dt>
                                <dd class="mt-1 text-sm text-gray-900 font-bold sm:mt-0">
                                    {{ prov.telefono || 'Sin información' }}
                                </dd>
                            </div>
                        </dl>
                    </div>



                </div>

                <nav class="grid gap-5 my-10">
                    <button v-if="!store?.authUser?.isAdmin && caseData.voto == null" @click="sendToCheck"
                        class="w-[60%] py-5 mx-auto bg-[#010c41] block rounded-md font-bold hover:bg-[#1F52C7] text-white cursor-pointer transition-all">
                        Enviar a revisión
                        <font-awesome-icon icon="paper-plane" class="ml-1" />
                    </button>
                    <button v-else-if="store?.authUser?.isAdmin" @click="openModalStatus"
                        class="w-[60%] py-5 mx-auto bg-[#010c41] block rounded-md font-bold hover:bg-[#1F52C7] text-white cursor-pointer transition-all">
                        Decisión del caso
                        <font-awesome-icon icon="gavel" class="ml-1" />
                    </button>

                    <button v-if="canEditPuntoCuenta && caseData?.punto_cuenta?.estatus == true"
                        @click="editPunto"
                        class="w-[60%] py-5 mx-auto bg-[#010c41] block rounded-md font-bold hover:bg-[#1F52C7] text-white cursor-pointer transition-all">
                        Punto de Cuenta
                        <font-awesome-icon icon="pen-to-square" class="ml-1" />
                    </button>

                </nav>

            </aside>

            <div class="w-full h-[100vh] relative md:p-5 xl:w-[70%] md:h-auto">
                <div class="px-4 py-5 text-center sm:px-6">
                    <h3 class="text-2xl font-bold text-white">
                        Recaudos
                    </h3>
                    <p class="mt-1 text-lg text-white gap-5">
                        Recaudos de {{ caseData?.persona?.nombre_completo }}
                    </p>
                </div>
                <div class="relative flex w-full gap-5 overflow-y-scroll text-gray-700 rounded-xl md:h-[70%]">

                    <div @click="openRecaudo(reca)" v-for="reca in caseData?.recaudos"
                        v-if="caseData?.recaudos?.length > 0"
                        class="border cursor-pointer w-[200px] h-[300px] border-gray-200 rounded-lg overflow-hidden flex flex-col justify-between shadow-md hover:shadow-2xl transition-shadow duration-300 bg-white">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200">
                            <h3 class="font-medium text-gray-700 capitalize truncate">{{ reca.nombre }}</h3>
                        </div>

                        <div class="flex justify-center items-center p-4 min-h-[150px]">
                            <img v-if="reca.mime_type?.toLowerCase().includes('image')" :src="reca.path"
                                :alt="reca.nombre" class="max-w-full max-h-[180px] object-contain rounded">
                            <div v-else class="text-5xl text-gray-500">
                                📄
                            </div>
                        </div>
                        <div class="px-4 py-3 border-t border-gray-200 text-center">
                            <button
                                class="inline-flex items-center gap-2 bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded transition-colors duration-200">
                                <font-awesome-icon icon="eye" />
                                Ver
                            </button>
                        </div>
                    </div>

                </div>

                <nav class="w-full rounded-full bottom-10 flex items-center justify-left gap-5 absolute mx-auto py-2">

                    <div @click="createPunto"
                        class="border cursor-pointer w-[200px] h-[300px] border-gray-200 rounded-lg overflow-hidden flex flex-col justify-between shadow-md hover:shadow-2xl transition-shadow duration-300 bg-white">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200">
                            <h3 class="font-medium text-gray-700 capitalize truncate">Punto de cuenta</h3>
                        </div>

                        <div class="flex justify-center items-center p-4 overflow-hidden min-h-[150px]">
                            <img class="max-w-full max-h-[180px] object-contain rounded"
                                :src="`/${caseData.punto_cuenta && caseData?.punto_cuenta?.estatus == true ? 'punto-cuenta.png' : 'form-punto.png'}`"
                                alt="" />
                        </div>
                        <div class="px-4 py-3 border-t border-gray-200 text-center">
                            <button
                                class="inline-flex items-center gap-2 bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded transition-colors duration-200">
                                <font-awesome-icon icon="eye" />
                                {{ caseData.punto_cuenta && caseData?.punto_cuenta?.estatus == true ? 'Ver punto de cuenta' : 'Punto de cuenta' }}
                            </button>
                        </div>
                    </div>



                    <div
                        :class="['border w-[200px] h-[300px] rounded-lg overflow-hidden flex flex-col justify-between shadow-md transition-all duration-300 bg-white',
                            tienePuntoCuenta ? 'border-gray-200 cursor-pointer hover:shadow-2xl' : 'border-gray-200 opacity-60 cursor-not-allowed bg-gray-50']"
                        :title="tienePuntoCuenta ? 'Crear o ver memorándum' : 'Debe crear primero el punto de cuenta'"
                        @click="tienePuntoCuenta && createMemoFromPDC()">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200">
                            <h3 class="font-medium text-gray-700 capitalize truncate">Memorándum</h3>
                        </div>

                        <div class="flex flex-col justify-center items-center gap-2 p-4 overflow-hidden min-h-[150px]">
                            <img class="max-w-full max-h-[120px] object-contain rounded"
                                :class="{ 'grayscale': !tienePuntoCuenta }"
                                :src="`/memo.png`"
                                alt="" />
                            <p v-if="!tienePuntoCuenta" class="text-center text-[11px] font-medium leading-snug text-amber-600">
                                Debe crear primero el punto de cuenta para generar el memorándum.
                            </p>
                        </div>
                        <div class="px-4 py-3 border-t border-gray-200 text-center">
                            <button
                                type="button"
                                :disabled="!tienePuntoCuenta"
                                :class="['inline-flex items-center gap-2 px-4 py-2 rounded transition-colors duration-200',
                                    tienePuntoCuenta ? 'bg-green-600 hover:bg-green-700 text-white' : 'bg-gray-300 text-gray-500 cursor-not-allowed']">
                                <font-awesome-icon v-if="tienePuntoCuenta" :icon="caseData?.punto_cuenta?.memorandum?.id ? 'eye' : 'plus'" />
                                <font-awesome-icon v-else icon="lock" />
                                {{ !tienePuntoCuenta ? 'Requiere punto de cuenta' : (caseData?.punto_cuenta?.memorandum?.id ? 'Ver Memorándum' : 'Crear Memorándum') }}
                            </button>
                        </div>
                    </div>
                </nav>
            </div>

        </article>
    </section>

    <!-- Hidden Printable Area -->
    <div v-if="memoToPrint" id="memo-printable-hidden" class="hidden">
        <MemoPreview :data="memoToPrint" />
    </div>

    <div v-if="puntoToPrint" id="punto-printable-hidden" class="hidden">
        <PuntoPreview :data="puntoToPrint" />
    </div>
</template>

<style scoped>
.animation-pulse {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% {
        transform: scale(0.8);
        box-shadow: 0 0 0 0 var(--pulse-color);
    }

    70% {
        transform: scale(1);
        box-shadow: 0 0 0 10px var(--pulse-color);
    }

    100% {
        transform: scale(0.8);
    }
}

#image {
    background-position: right bottom 0px;
    background-image: url(/Bg-welcome.svg) !important;
    background-repeat: no-repeat;
    background-size: cover;
}

@media print {
  body * {
    visibility: hidden;
  }
  #memo-printable-hidden, #memo-printable-hidden *,
  #punto-printable-hidden, #punto-printable-hidden * {
    visibility: visible;
  }
  #memo-printable-hidden, #punto-printable-hidden {
    position: absolute;
    left: 0;
    top: 0;
    width: 100%;
    display: block !important;
  }
}
</style>
