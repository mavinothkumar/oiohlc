<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trading Journal - Live Strategy Tracker</title>
    <!-- Tailwind CSS (via CDN for simplicity, though project has it built-in) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.13.3/dist/cdn.min.js"></script>
    <!-- Axios -->
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <!-- Protobuf JS -->
    <script src="https://cdn.jsdelivr.net/npm/protobufjs@7.2.5/dist/protobuf.min.js"></script>

    <!-- SortableJS -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }
        .glass-panel {
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
    </style>
</head>
<body class="bg-slate-900 text-slate-200 min-h-screen font-sans" x-data="tradingJournal()">

<div class="container mx-auto px-4 py-8">
    <header class="flex flex-wrap justify-between items-center gap-4 mb-8">
        <div>
            <h1 class="text-3xl font-bold text-transparent bg-clip-text bg-gradient-to-r from-blue-400 to-emerald-400">Trading Journal</h1>
            <p class="text-slate-400 mt-1">Live Strategy Tracker (Upstox WebSocket) &bull; 5 Expiries Tracker</p>
        </div>
        <div class="flex flex-wrap gap-3 items-center">
            <!-- Common / Bulk Time Update Control -->
            <div class="flex flex-wrap items-center gap-2 bg-slate-800/90 border border-slate-700/80 px-3 py-1.5 rounded-lg shadow-lg">
                <span class="text-xs font-semibold text-slate-300 uppercase tracking-wider flex items-center gap-1.5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    Common Time:
                </span>
                <label class="text-xs text-slate-400">Entry</label>
                <input type="time" x-model="commonEntryTime" min="09:15" max="15:30" class="bg-slate-900 border border-slate-700 rounded px-2 py-1 text-sm text-white focus:ring-2 focus:ring-amber-500 outline-none">
                <label class="text-xs text-slate-400">Exit</label>
                <input type="time" x-model="commonExitTime" min="09:15" max="15:30" class="bg-slate-900 border border-slate-700 rounded px-2 py-1 text-sm text-white focus:ring-2 focus:ring-amber-500 outline-none">
                <button x-show="commonExitTime" @click="commonExitTime = ''" type="button" class="text-slate-400 hover:text-rose-400 text-xs px-1.5 py-1 rounded bg-slate-900 border border-slate-700" title="Clear Common Exit Time">&times;</button>
                <button @click="updateAllTimes()" :disabled="isUpdatingTimes" class="bg-amber-600 hover:bg-amber-500 disabled:opacity-50 text-white px-3 py-1 rounded text-sm font-medium transition-colors flex items-center gap-1.5 shadow-sm" title="Apply entry & exit times to all strategies and recalculate prices">
                    <svg x-show="!isUpdatingTimes" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <svg x-show="isUpdatingTimes" class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span x-text="isUpdatingTimes ? 'Updating...' : 'Apply to All'"></span>
                </button>
            </div>

            <div class="flex items-center gap-2 bg-slate-800/50 border border-slate-700/50 px-3 py-2 rounded-lg">
                <span class="relative flex h-3 w-3">
                  <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75" x-show="wsConnected"></span>
                  <span class="relative inline-flex rounded-full h-3 w-3" :class="wsConnected ? 'bg-emerald-500' : 'bg-red-500'"></span>
                </span>
                <span class="text-sm text-slate-400" x-text="wsConnected ? 'Live Feed Connected' : 'Disconnected'"></span>
            </div>

            <!-- New Strategy from Template Button -->
            <button @click="openTemplateModal()" class="bg-indigo-600 hover:bg-indigo-500 text-white px-4 py-2 rounded-lg font-medium transition-colors shadow-lg shadow-indigo-500/30 flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path d="M7 3a1 1 0 000 2h6a1 1 0 100-2H7z" />
                    <path fill-rule="evenodd" d="M4 7a1 1 0 011-1h10a1 1 0 011 1v11a1 1 0 01-1 1H5a1 1 0 01-1-1V7zm3 4a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd" />
                </svg>
                New Strategy from Template
            </button>

            <!-- Existing Blank Panel Button -->
            <button @click="addNewPanel()" class="bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 rounded-lg font-medium transition-colors shadow-lg shadow-blue-500/30 flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd" />
                </svg>
                New Strategy Panel
            </button>
        </div>
    </header>

    <div class="space-y-6" x-init="initSortable($el)">
        <!-- Panels Loop -->
        <template x-for="(panel, pIndex) in panels" :key="panel.id || panel.temp_id">
            <div class="glass-panel rounded-xl overflow-hidden shadow-2xl transition-all" :class="getAlertLegsCount(panel) > 0 ? 'border border-rose-500/40 ring-1 ring-rose-500/20' : ''">
                <!-- Panel Header -->
                <div class="bg-slate-800/80 px-6 py-4 flex flex-wrap justify-between items-center border-b" :class="getAlertLegsCount(panel) > 0 ? 'border-rose-500/40 bg-slate-800/95' : 'border-slate-700/50'">
                    <div class="flex items-center gap-4 flex-1">
                        <!-- Drag Handle -->
                        <div class="drag-handle cursor-move text-slate-500 hover:text-slate-300 transition-colors" title="Drag to reorder">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16" />
                            </svg>
                        </div>

                        <!-- Toggle Button -->
                        <button @click="togglePanel(panel)" class="relative text-slate-400 hover:text-white transition-colors p-1" title="Toggle Legs">
                            <!-- Up Arrow (Shown when expanded) -->
                            <svg x-show="panel.is_expanded" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M14.707 12.707a1 1 0 01-1.414 0L10 9.414l-3.293 3.293a1 1 0 01-1.414-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 010 1.414z" clip-rule="evenodd" />
                            </svg>
                            <!-- Down Arrow (Shown when collapsed) -->
                            <svg x-show="!panel.is_expanded" x-cloak xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>

                            <!-- Red ping indicator on arrow when collapsed and alert exists -->
                            <span x-show="!panel.is_expanded && getAlertLegsCount(panel) > 0" class="absolute -top-0.5 -right-0.5 flex h-2.5 w-2.5">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-rose-500"></span>
                            </span>
                        </button>

                        <input type="text" x-model="panel.name" placeholder="Strategy Name (e.g., Short Straddle)" class="bg-slate-900 border border-slate-700 rounded-md px-3 py-1.5 text-white focus:ring-2 focus:ring-blue-500 outline-none w-64">

                        <div class="flex items-center gap-2">
                            <label class="text-sm text-slate-400">Entry Time:</label>
                            <input type="time" x-model="panel.entry_time" min="09:15" max="15:30" class="bg-slate-900 border border-slate-700 rounded-md px-3 py-1.5 text-white focus:ring-2 focus:ring-blue-500 outline-none">
                        </div>

                        <div class="flex items-center gap-2">
                            <label class="text-sm text-slate-400">Exit Time:</label>
                            <input type="time" x-model="panel.exit_time" min="09:15" max="15:30" class="bg-slate-900 border border-slate-700 rounded-md px-3 py-1.5 text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            <button x-show="panel.exit_time" @click="panel.exit_time = null" type="button" class="text-slate-400 hover:text-rose-400 text-xs px-2 py-1.5 rounded bg-slate-900 border border-slate-700 transition-colors" title="Clear Exit Time (Use Live Stream)">&times;</button>
                        </div>

                        <!-- Alert Notification Badge in Strategy Header -->
                        <div x-show="getAlertLegsCount(panel) > 0" @click="if(!panel.is_expanded) togglePanel(panel)" class="cursor-pointer flex items-center gap-1.5 bg-rose-500/20 border border-rose-500/50 hover:bg-rose-500/30 text-rose-300 px-3 py-1 rounded-lg text-xs font-semibold animate-pulse shadow-sm transition-colors" title="Click to view alerting strikes">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-rose-400 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                            </svg>
                            <span x-text="getAlertLegsCount(panel) + ' Strike' + (getAlertLegsCount(panel) > 1 ? 's' : '') + ' Alert (50%+)'"></span>
                        </div>
                    </div>

                    <div class="flex items-center gap-4 mt-4 sm:mt-0">
                        <div class="px-4 py-1.5 rounded-lg bg-slate-900 border border-slate-700 flex items-center gap-3 min-w-[230px]">
                            <span class="text-sm text-slate-400">Total P&L:</span>
                            <span class="font-bold text-lg" :class="calculatePanelPnL(panel) >= 0 ? 'text-emerald-400' : 'text-rose-400'" x-text="formatCurrency(calculatePanelPnL(panel))"></span>
                            <span x-show="isPanelExited(panel)" class="text-[10px] font-semibold uppercase tracking-wider px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/40">Exited</span>
                            <span x-show="!isPanelExited(panel)" class="text-[10px] font-semibold uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">Live</span>
                        </div>

                        <button @click="clonePanel(panel)" class="bg-indigo-600 hover:bg-indigo-500 text-white px-3 py-1.5 rounded-md text-sm transition-colors flex items-center gap-1">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                            </svg>
                            Clone
                        </button>
                        <button @click="savePanel(panel)" class="bg-emerald-600 hover:bg-emerald-500 text-white px-3 py-1.5 rounded-md text-sm transition-colors flex items-center gap-1">
                            Save
                        </button>
                        <button @click="deletePanel(panel.id, pIndex)" class="bg-rose-900/50 hover:bg-rose-800 text-rose-300 px-3 py-1.5 rounded-md text-sm transition-colors">
                            Delete
                        </button>
                    </div>
                </div>

                <!-- Panel Legs -->
                <div class="p-6" x-show="panel.is_expanded">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                            <tr class="text-xs uppercase text-slate-400 border-b border-slate-700/50">
                                <th class="pb-3 px-2 font-medium">Strike</th>
                                <th class="pb-3 px-2 font-medium">Type</th>
                                <th class="pb-3 px-2 font-medium">Expiry</th>
                                <th class="pb-3 px-2 font-medium">Qty (Lots)</th>
                                <th class="pb-3 px-2 font-medium">Side</th>
                                <th class="pb-3 px-2 font-medium text-right">Entry Price</th>
                                <th class="pb-3 px-2 font-medium text-right" x-text="isPanelExited(panel) ? 'Exit Price' : 'Live Price'"></th>
                                <th class="pb-3 px-2 font-medium text-right">Diff Pts</th>
                                <th class="pb-3 px-2 font-medium text-right">Change %</th>
                                <th class="pb-3 px-2 font-medium text-right">P&L</th>
                                <th class="pb-3 px-2 font-medium text-center">Action</th>
                            </tr>
                            </thead>
                            <tbody class="text-sm">
                            <template x-for="(leg, lIndex) in panel.legs" :key="lIndex">
                                <tr :class="isChangeAlert(leg, panel) ? 'bg-rose-950/40 border-b border-rose-800/40 hover:bg-rose-900/40 transition-colors' : 'border-b border-slate-700/30 hover:bg-slate-800/30 transition-colors'">
                                    <td class="py-3 px-2">
                                        <input type="number" x-model="leg.strike_price" placeholder="Strike" :class="isChangeAlert(leg, panel) ? 'w-24 bg-slate-900 border border-rose-500/70 text-rose-200 rounded px-2 py-1 focus:ring-1 focus:ring-rose-500 outline-none' : 'w-24 bg-slate-900 border border-slate-700 rounded px-2 py-1 focus:ring-1 focus:ring-blue-500 outline-none'">
                                    </td>
                                    <td class="py-3 px-2">
                                        <select x-model="leg.option_type" class="bg-slate-900 border border-slate-700 rounded px-2 py-1 focus:ring-1 focus:ring-blue-500 outline-none text-white">
                                            <option value="CE">CE</option>
                                            <option value="PE">PE</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-2">
                                        <select x-model="leg.expiry_type" class="bg-slate-900 border border-slate-700 rounded px-2 py-1 focus:ring-1 focus:ring-blue-500 outline-none text-white w-32 text-xs">
                                            <template x-for="exp in availableExpiries" :key="exp.value">
                                                <option :value="exp.value" x-text="exp.label" :selected="leg.expiry_type === exp.value"></option>
                                            </template>
                                            <template x-if="!availableExpiries || availableExpiries.length === 0">
                                                <option value="Current">Current</option>
                                                <option value="Next">Next</option>
                                            </template>
                                        </select>
                                    </td>
                                    <td class="py-3 px-2">
                                        <select :value="leg.quantity" @change="leg.quantity = Number($event.target.value)" class="bg-slate-900 border border-slate-700 rounded px-2 py-1 focus:ring-1 focus:ring-blue-500 outline-none text-white w-24">
                                            <template x-for="i in 10" :key="i">
                                                <option :value="i * 65" :selected="leg.quantity == (i * 65)" x-text="i + ' (' + (i * 65) + ')'"></option>
                                            </template>
                                        </select>
                                    </td>
                                    <td class="py-3 px-2">
                                        <select x-model="leg.side" class="bg-slate-900 border border-slate-700 rounded px-2 py-1 focus:ring-1 focus:ring-blue-500 outline-none" :class="leg.side === 'Buy' ? 'text-blue-400' : 'text-rose-400'">
                                            <option value="Buy">Buy</option>
                                            <option value="Sell">Sell</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-2 text-right font-mono" x-text="formatPrice(leg.entry_price)"></td>
                                    <td class="py-3 px-2 text-right font-mono font-medium" :class="(panel.exit_time && leg.exit_price !== null && leg.exit_price !== undefined) ? 'text-amber-300' : 'text-emerald-400'" x-text="formatPrice(getLivePrice(leg, panel))"></td>
                                    <td class="py-3 px-2 text-right font-mono" :class="calculateLegPnL(leg, panel) >= 0 ? 'text-emerald-400' : 'text-rose-400'" x-text="getDiffPts(leg, panel) > 0 ? '+'+getDiffPts(leg, panel).toFixed(2) : getDiffPts(leg, panel).toFixed(2)"></td>
                                    <td class="py-3 px-2 text-right font-mono text-xs">
                                        <span :class="isChangeAlert(leg, panel) ? 'inline-block bg-rose-500/25 text-rose-300 border border-rose-500/50 font-bold px-1.5 py-0.5 rounded shadow-sm' : (calculateLegPnL(leg, panel) >= 0 ? 'text-emerald-400' : 'text-rose-400')" x-text="(getChangePct(leg, panel) > 0 ? '+' : '') + getChangePct(leg, panel).toFixed(2) + '%'"></span>
                                    </td>
                                    <td class="py-3 px-2 text-right font-mono font-bold" :class="calculateLegPnL(leg, panel) >= 0 ? 'text-emerald-400' : 'text-rose-400'" x-text="formatCurrency(calculateLegPnL(leg, panel))"></td>
                                    <td class="py-3 px-2 text-center">
                                        <button @click="panel.legs.splice(lIndex, 1)" class="text-slate-500 hover:text-rose-400 transition-colors p-1" title="Remove Leg">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">
                        <button @click="addLeg(panel)" class="text-sm text-blue-400 hover:text-blue-300 flex items-center gap-1 transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd" />
                            </svg>
                            Add Strategy Leg
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Empty State -->
        <div x-show="panels.length === 0" class="text-center py-20 glass-panel rounded-xl">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mx-auto text-slate-500 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
            </svg>
            <h3 class="text-xl font-medium text-slate-300">No Strategies Found</h3>
            <p class="text-slate-400 mt-2">Create your first strategy panel to start tracking.</p>
            <button @click="addNewPanel()" class="mt-4 bg-blue-600 hover:bg-blue-500 text-white px-6 py-2 rounded-lg font-medium transition-colors">
                Create Panel
            </button>
        </div>
    </div>
</div>

<!-- Enterprise Toast Notifications -->
<div class="fixed top-5 right-5 z-[70] flex flex-col gap-3 w-full max-w-sm pointer-events-none">
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-show="toast.visible"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-2 scale-95"
            class="pointer-events-auto rounded-xl bg-slate-900/95 backdrop-blur-md border shadow-2xl p-4 flex items-start gap-3"
            :class="{
                'border-emerald-500/40 shadow-emerald-950/40': toast.type === 'success',
                'border-rose-500/40 shadow-rose-950/40': toast.type === 'error',
                'border-amber-500/40 shadow-amber-950/40': toast.type === 'warning',
                'border-blue-500/40 shadow-blue-950/40': toast.type === 'info'
            }"
        >
            <div class="flex-shrink-0 mt-0.5">
                <template x-if="toast.type === 'success'">
                    <div class="h-8 w-8 rounded-lg bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" /></svg>
                    </div>
                </template>
                <template x-if="toast.type === 'error'">
                    <div class="h-8 w-8 rounded-lg bg-rose-500/15 border border-rose-500/30 flex items-center justify-center text-rose-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" /></svg>
                    </div>
                </template>
                <template x-if="toast.type === 'warning'">
                    <div class="h-8 w-8 rounded-lg bg-amber-500/15 border border-amber-500/30 flex items-center justify-center text-amber-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" /></svg>
                    </div>
                </template>
                <template x-if="toast.type === 'info'">
                    <div class="h-8 w-8 rounded-lg bg-blue-500/15 border border-blue-500/30 flex items-center justify-center text-blue-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" /></svg>
                    </div>
                </template>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-white" x-text="toast.title"></p>
                <p class="text-xs text-slate-400 mt-0.5 leading-relaxed" x-text="toast.message"></p>
            </div>
            <button @click="dismissToast(toast.id)" class="text-slate-500 hover:text-slate-200 transition-colors p-0.5">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
            </button>
        </div>
    </template>
</div>

<!-- Enterprise Confirmation Modal -->
<div x-show="confirmModal.show" x-cloak @keydown.escape.window="if(confirmModal.show && !confirmModal.isProcessing) confirmModal.show = false" class="fixed inset-0 z-[60] overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 py-6 text-center">
        <div x-show="confirmModal.show"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             @click="if(!confirmModal.isProcessing) confirmModal.show = false"
             class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm"></div>

        <div x-show="confirmModal.show"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 scale-95 translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100 translate-y-0" x-transition:leave-end="opacity-0 scale-95 translate-y-2"
             class="relative inline-block w-full max-w-md text-left align-middle bg-slate-900 border border-slate-700/80 rounded-2xl shadow-2xl overflow-hidden">
            <div class="p-6">
                <div class="flex items-start gap-4">
                    <div class="flex-shrink-0 h-11 w-11 rounded-xl bg-rose-500/15 border border-rose-500/30 flex items-center justify-center text-rose-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-white" x-text="confirmModal.title"></h3>
                        <p class="text-sm text-slate-300 mt-1" x-text="confirmModal.message"></p>
                        <div x-show="confirmModal.detail" class="mt-3 px-3 py-2 rounded-lg bg-slate-800/80 border border-slate-700/70 text-xs font-medium text-slate-200" x-text="confirmModal.detail"></div>
                        <p class="text-xs text-slate-500 mt-3" x-text="confirmModal.subtext"></p>
                    </div>
                </div>
            </div>
            <div class="bg-slate-950/60 border-t border-slate-800 px-6 py-3.5 flex items-center justify-end gap-3">
                <button type="button" :disabled="confirmModal.isProcessing" @click="confirmModal.show = false" class="px-4 py-2 rounded-lg text-sm font-medium text-slate-300 hover:text-white hover:bg-slate-800 border border-slate-700/80 transition-colors disabled:opacity-50" x-text="confirmModal.cancelText"></button>
                <button type="button" :disabled="confirmModal.isProcessing" @click="executeConfirm()" class="px-4 py-2 rounded-lg text-sm font-semibold text-white bg-rose-600 hover:bg-rose-500 shadow-lg shadow-rose-600/25 transition-colors flex items-center gap-2 disabled:opacity-50">
                    <svg x-show="confirmModal.isProcessing" class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span x-text="confirmModal.isProcessing ? 'Deleting...' : confirmModal.confirmText"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Popup: New Strategy From Template (Enterprise) -->
<div x-show="showTemplateModal" x-cloak @keydown.escape.window="if(showTemplateModal && !isGenerating) showTemplateModal = false" class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 py-6 text-center">
        <!-- Backdrop -->
        <div x-show="showTemplateModal"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             @click="if(!isGenerating) showTemplateModal = false"
             class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm"></div>

        <!-- Modal Card -->
        <div x-show="showTemplateModal"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 scale-95 translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100 translate-y-0" x-transition:leave-end="opacity-0 scale-95 translate-y-2"
             class="relative inline-block w-full max-w-xl text-left align-middle bg-slate-900 border border-slate-700/80 rounded-2xl shadow-2xl overflow-hidden">

            <!-- Modal Header -->
            <div class="px-6 py-4 bg-slate-800/60 border-b border-slate-700/70 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-indigo-500/15 border border-indigo-500/30 flex items-center justify-center text-indigo-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                            <path d="M7 3a1 1 0 000 2h6a1 1 0 100-2H7z" />
                            <path fill-rule="evenodd" d="M4 7a1 1 0 011-1h10a1 1 0 011 1v11a1 1 0 01-1 1H5a1 1 0 01-1-1V7zm3 4a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div>
                        <h3 id="modal-title" class="text-lg font-semibold text-white">Generate Strategy from Template</h3>
                        <p class="text-xs text-slate-400">Configure strike selection, expiry, and execution window</p>
                    </div>
                </div>
                <button type="button" @click="showTemplateModal = false" class="text-slate-400 hover:text-white p-1.5 rounded-lg hover:bg-slate-700/50 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                </button>
            </div>

            <form @submit.prevent="generateFromTemplate()">
                <div class="p-6 space-y-5">
                    <!-- Strategy Selection -->
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Strategy Template</label>
                        <select x-model="templateForm.strategy_id" required class="w-full bg-slate-950/80 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                            <option value="">-- Choose Strategy --</option>
                            <template x-for="strat in backtestStrategies" :key="strat.id">
                                <option :value="strat.id" x-text="strat.name + ' (v' + strat.version + ')'"></option>
                            </template>
                        </select>
                    </div>

                    <!-- Expiry & ATM Strike -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Target Expiry</label>
                            <select x-model="templateForm.expiry_type" class="w-full bg-slate-950/80 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                                <template x-for="exp in availableExpiries" :key="exp.value">
                                    <option :value="exp.value" x-text="exp.label"></option>
                                </template>
                                <template x-if="!availableExpiries || availableExpiries.length === 0">
                                    <option value="Current">Current</option>
                                    <option value="Next">Next</option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">NIFTY ATM Strike</label>
                            <input type="number" step="50" x-model="templateForm.atm" placeholder="e.g. 24500" required class="w-full bg-slate-950/80 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                        </div>
                    </div>

                    <!-- Start Time & End Time -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Start Time (Entry)</label>
                            <input type="time" x-model="templateForm.entry_time" min="09:15" max="15:30" required class="w-full bg-slate-950/80 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400">End Time (Exit)</label>
                                <button x-show="templateForm.exit_time" @click="templateForm.exit_time = ''" type="button" class="text-[11px] text-rose-400 hover:text-rose-300 font-medium">Clear (Live)</button>
                            </div>
                            <input type="time" x-model="templateForm.exit_time" min="09:15" max="15:30" class="w-full bg-slate-950/80 border border-slate-700 rounded-xl px-3.5 py-2.5 text-sm text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
                        </div>
                    </div>

                    <!-- Auto BUY Hedge & Max Margin Budget -->
                    <div class="rounded-xl bg-slate-950/70 border border-slate-700/80 p-3.5 flex items-center justify-between gap-3">
                        <label class="flex items-center gap-2.5 cursor-pointer select-none">
                            <input type="checkbox" x-model="templateForm.auto_hedge" class="rounded border-slate-600 bg-slate-900 text-indigo-500 focus:ring-indigo-500 cursor-pointer">
                            <div>
                                <div class="text-xs font-semibold text-white">Auto-Add BUY Hedges (Broker Margin API)</div>
                                <div class="text-[11px] text-slate-400">Adds OTM BUY legs &amp; alerts if margin exceeds target</div>
                            </div>
                        </label>
                        <div class="flex items-center gap-1.5 shrink-0" x-show="templateForm.auto_hedge">
                            <span class="text-xs text-slate-400 font-medium">Max ₹</span>
                            <input type="number" step="0.5" min="0.5" max="100" x-model="templateForm.target_margin_lakhs" class="w-16 bg-slate-900 border border-slate-700 rounded-lg px-2 py-1 text-xs font-mono text-emerald-300 text-center focus:ring-2 focus:ring-indigo-500 outline-none">
                            <span class="text-xs text-slate-400 font-medium">L</span>
                        </div>
                    </div>

                    <!-- Info Callout -->
                    <div class="rounded-xl bg-slate-800/50 border border-slate-700/60 px-4 py-3 flex items-start gap-2.5 text-xs text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-indigo-400 flex-shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                        </svg>
                        <span>Legs auto-calculate from ATM (ITM: ATM-50, OTM: ATM+50). Leave <strong>End Time</strong> blank to stream live P&amp;L, or set an End Time to compute from database history.</span>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="bg-slate-950/60 border-t border-slate-800 px-6 py-4 flex items-center justify-end gap-3">
                    <button type="button" :disabled="isGenerating" @click="showTemplateModal = false" class="px-4 py-2 rounded-lg text-sm font-medium text-slate-300 hover:text-white hover:bg-slate-800 border border-slate-700/80 transition-colors disabled:opacity-50">
                        Cancel
                    </button>
                    <button type="submit" :disabled="isGenerating" class="bg-indigo-600 hover:bg-indigo-500 text-white px-5 py-2 rounded-lg text-sm font-semibold shadow-lg shadow-indigo-600/25 transition-colors flex items-center gap-2 disabled:opacity-50">
                        <svg x-show="isGenerating" class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span x-text="isGenerating ? 'Generating...' : 'Generate Strategy'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('tradingJournal', () => ({
            panels: [],
            livePrices: {}, // { instrument_key: price }
            wsConnected: false,
            socket: null,
            protobufRoot: null,

            // Common Time State
            commonEntryTime: '09:20',
            commonExitTime: '',
            isUpdatingTimes: false,

            // Toast & Confirm Modal State
            toasts: [],
            confirmModal: {
                show: false,
                title: '',
                message: '',
                detail: '',
                subtext: '',
                confirmText: 'Confirm',
                cancelText: 'Cancel',
                onConfirm: null,
                isProcessing: false,
            },

            // Modal State
            showTemplateModal: false,
            isGenerating: false,
            availableExpiries: @json($availableExpiries ?? []),
            backtestStrategies: @json($backtestStrategies ?? []),
            templateForm: {
                strategy_id: @json($backtestStrategies->first()->id ?? ''),
                expiry_type: 'Current',
                atm: '',
                entry_time: '09:20',
                exit_time: '',
                auto_hedge: true,
                target_margin_lakhs: 8.5
            },

            notify(type, title, message, duration = 4000) {
                const id = Date.now() + Math.random();
                this.toasts.push({ id, type, title, message, visible: true });
                if (duration > 0) {
                    setTimeout(() => this.dismissToast(id), duration);
                }
            },

            dismissToast(id) {
                const toast = this.toasts.find(t => t.id === id);
                if (toast) toast.visible = false;
                setTimeout(() => {
                    this.toasts = this.toasts.filter(t => t.id !== id);
                }, 200);
            },

            openConfirm({ title, message, detail = '', subtext = '', confirmText = 'Confirm', cancelText = 'Cancel', onConfirm }) {
                this.confirmModal = {
                    show: true,
                    title,
                    message,
                    detail,
                    subtext,
                    confirmText,
                    cancelText,
                    onConfirm,
                    isProcessing: false,
                };
            },

            async executeConfirm() {
                if (!this.confirmModal.onConfirm || this.confirmModal.isProcessing) return;
                this.confirmModal.isProcessing = true;
                try {
                    await this.confirmModal.onConfirm();
                    this.confirmModal.show = false;
                } finally {
                    this.confirmModal.isProcessing = false;
                }
            },

            async init() {
                await this.fetchPanels();
                await this.initProtobuf();
                await this.connectWebsocket();
            },

            openTemplateModal() {
                if (!this.templateForm.strategy_id && this.backtestStrategies.length > 0) {
                    this.templateForm.strategy_id = this.backtestStrategies[0].id;
                }
                this.showTemplateModal = true;
            },

            async updateAllTimes() {
                if (!this.commonEntryTime) {
                    this.notify('warning', 'Missing Entry Time', 'Please select a valid entry time before applying.');
                    return;
                }

                if (this.panels.length === 0) {
                    this.notify('info', 'No Strategies', 'There are no strategy panels to update.');
                    return;
                }

                // 1. Instantly update all panels in local state
                this.panels.forEach(panel => {
                    panel.entry_time = this.commonEntryTime;
                    panel.exit_time = this.commonExitTime || null;
                });

                this.isUpdatingTimes = true;

                try {
                    // 2. Persist in database for all panels
                    await axios.post('/trading-journal/update-all-times', {
                        entry_time: this.commonEntryTime,
                        exit_time: this.commonExitTime || null
                    });

                    // 3. Re-fetch panels in merge-only mode to update entry_price matching new entry time without disturbing panel orders
                    await this.fetchPanels(true);
                    this.subscribeToInstruments();
                    this.notify('success', 'Times Updated', 'Entry and exit times applied across all strategies.');
                } catch (error) {
                    console.error('Error updating all strategy times:', error);
                    this.notify('error', 'Update Failed', 'Failed to update all strategy times.');
                } finally {
                    this.isUpdatingTimes = false;
                }
            },

            async generateFromTemplate() {
                if (!this.templateForm.strategy_id || !this.templateForm.atm) {
                    this.notify('warning', 'Incomplete Form', 'Please select a strategy template and enter an ATM strike.');
                    return;
                }

                this.isGenerating = true;

                try {
                    const response = await axios.post('/trading-journal/from-template', {
                        strategy_id: this.templateForm.strategy_id,
                        atm: this.templateForm.atm,
                        expiry_type: this.templateForm.expiry_type || 'Current',
                        entry_time: this.templateForm.entry_time || '09:15',
                        exit_time: this.templateForm.exit_time || null,
                        auto_hedge: !!this.templateForm.auto_hedge,
                        target_margin_lakhs: parseFloat(this.templateForm.target_margin_lakhs) || 8.5
                    });

                    if (response.data.success) {
                        // Refetch panels to reflect updated keys and entries
                        await this.fetchPanels();
                        this.subscribeToInstruments();
                        this.showTemplateModal = false;

                        // Reset ATM
                        this.templateForm.atm = '';
                        const marginInfo = response.data.margin;
                        if (marginInfo && marginInfo.alert) {
                            this.notify('error', 'Margin Limit Alert', marginInfo.message, 10000);
                            window.alert(marginInfo.message);
                        } else if (marginInfo && marginInfo.message) {
                            this.notify('success', 'Strategy & BUY Hedges Added', marginInfo.message, 6000);
                        } else {
                            this.notify('success', 'Strategy Generated', 'New strategy panel created from template.');
                        }
                    }
                } catch (error) {
                    console.error('Error generating strategy from template:', error);
                    this.notify('error', 'Generation Failed', error.response?.data?.error || 'Failed to generate strategy.');
                } finally {
                    this.isGenerating = false;
                }
            },

            async fetchPanels(mergeOnly = false) {
                try {
                    const response = await axios.get('/trading-journal/data');

                    // Read the saved states from localStorage
                    let savedState = JSON.parse(localStorage.getItem('trading_panel_states')) || {};

                    if (mergeOnly && this.panels.length > 0) {
                        // Merge-only mode: update each panel's legs/prices in-place by id,
                        // preserving the current UI order (no reordering from backend).
                        const fetchedMap = {};
                        response.data.forEach(p => { fetchedMap[p.id] = p; });

                        this.panels = this.panels.map(panel => {
                            const fresh = panel.id ? fetchedMap[panel.id] : null;
                            if (!fresh) return panel; // unsaved/new panel — leave untouched
                            return { ...fresh, is_expanded: panel.is_expanded };
                        });
                    } else {
                        // Full replace: order comes from backend (sort_order asc)
                        this.panels = response.data.map(panel => {
                            let isExpanded = savedState[panel.id] !== undefined ? savedState[panel.id] : true;
                            return { ...panel, is_expanded: isExpanded };
                        });
                    }
                } catch (error) {
                    console.error('Error fetching panels:', error);
                }
            },

            // NEW: Function to toggle and immediately save to local storage
            togglePanel(panel) {
                panel.is_expanded = !panel.is_expanded;

                let savedState = JSON.parse(localStorage.getItem('trading_panel_states')) || {};
                let panelKey = panel.id || panel.temp_id;
                savedState[panelKey] = panel.is_expanded;

                localStorage.setItem('trading_panel_states', JSON.stringify(savedState));
            },

            clonePanel(panel) {
                // 1. Create a deep copy so we don't accidentally mutate the original panel
                let clonedPanel = JSON.parse(JSON.stringify(panel));

                // 2. Reset the panel ID to null so the backend treats it as a new insert
                clonedPanel.id = null;

                // Optional: Append an indicator to the name
                clonedPanel.name = clonedPanel.name + ' (Clone)';

                // 3. Reset the IDs of all legs so they are inserted as new rows in the DB
                clonedPanel.legs = clonedPanel.legs.map(leg => {
                    leg.id = null;
                    return leg;
                });

                // 4. Unshift places the cloned panel at the very top of your list
                this.panels.unshift(clonedPanel);
            },

            initSortable(el) {
                setTimeout(() => {
                    Sortable.create(el, {
                        handle: '.drag-handle',
                        animation: 150,
                        ghostClass: 'opacity-50',
                        onEnd: async (evt) => {
                            let oldIndex = evt.oldDraggableIndex;
                            let newIndex = evt.newDraggableIndex;

                            if (oldIndex !== newIndex) {
                                // 1. Get the raw un-proxied array from Alpine
                                let rawPanels = Alpine.raw(this.panels);

                                // 2. Move the item in the array to match Sortable's new DOM order
                                let movedItem = rawPanels.splice(oldIndex, 1)[0];
                                rawPanels.splice(newIndex, 0, movedItem);

                                // 3. Reassign the array back to Alpine to safely lock in the state
                                this.panels = rawPanels;

                                // 4. Send the new order to the backend
                                let orderedIds = this.panels
                                    .map(panel => panel.id)
                                    .filter(id => id !== null);

                                try {
                                    await axios.post('/trading-journal/panel/reorder', {
                                        ordered_ids: orderedIds
                                    });
                                    console.log('Panel order saved successfully.');
                                } catch (error) {
                                    console.error('Failed to save panel order:', error);
                                }
                            }
                        }
                    });
                }, 100);
            },

            addNewPanel() {
                this.panels.unshift({
                    id: null,
                    temp_id: 'temp_' + Date.now(),
                    name: 'New Strategy',
                    entry_time: '09:15',
                    exit_time: null,
                    is_expanded: true, // Remains open by default on creation
                    legs: [
                        { strike_price: '', option_type: 'CE', expiry_type: 'Current', quantity: 65, side: 'Sell', entry_price: 0, exit_price: null, instrument_key: null }
                    ]
                });
            },

            addLeg(panel) {
                panel.legs.push({
                    strike_price: panel.legs.length > 0 ? panel.legs[panel.legs.length - 1].strike_price : '',
                    option_type: 'PE',
                    expiry_type: 'Current',
                    quantity: 65,
                    side: 'Sell',
                    entry_price: 0,
                    exit_price: null,
                    instrument_key: null
                });
            },

            async savePanel(panel) {
                if (!panel.name || panel.legs.length === 0) {
                    this.notify('warning', 'Validation Error', 'Please fill out the strategy name and add at least one leg.');
                    return;
                }
                try {
                    const response = await axios.post('/trading-journal/panel', panel);
                    if (response.data.success) {
                        const saved = response.data.panel;

                        // For brand-new panels (no id yet), assign the real id first so
                        // fetchPanels(mergeOnly) can match it in the panels array by id.
                        if (!panel.id) {
                            const idx = this.panels.findIndex(p => p === panel);
                            if (idx !== -1) {
                                this.panels[idx] = { ...this.panels[idx], id: saved.id };
                            }
                        }

                        // Merge-fetch: pulls entry_price / instrument_key from backend
                        // without reordering the panels array.
                        await this.fetchPanels(true);
                        this.subscribeToInstruments();
                        this.notify('success', 'Panel Saved', `"${panel.name}" has been updated.`);
                    }
                } catch (error) {
                    console.error('Error saving panel:', error);
                    this.notify('error', 'Save Failed', 'Failed to save strategy panel.');
                }
            },

            deletePanel(id, index) {
                const panel = this.panels[index];
                const legCount = panel?.legs?.length || 0;
                this.openConfirm({
                    title: 'Delete Strategy Panel',
                    message: 'Are you sure you want to delete this strategy panel?',
                    detail: `${panel?.name || 'Untitled Strategy'} • ${legCount} ${legCount === 1 ? 'leg' : 'legs'}`,
                    subtext: 'This action permanently removes the strategy and its legs from your journal.',
                    confirmText: 'Delete Strategy',
                    cancelText: 'Cancel',
                    onConfirm: async () => {
                        if (id) {
                            try {
                                await axios.post(`/trading-journal/panel/delete/${id}`);
                            } catch (e) {
                                console.error('Error deleting panel:', e);
                                this.notify('error', 'Delete Failed', 'Could not delete the strategy panel.');
                                return;
                            }
                        }
                        this.panels.splice(index, 1);
                        this.notify('success', 'Panel Deleted', `"${panel?.name || 'Strategy'}" has been removed.`);
                    }
                });
            },

            isPanelExited(panel) {
                return Boolean(panel && panel.exit_time && panel.legs && panel.legs.some(l => l.exit_price !== null && l.exit_price !== undefined));
            },

            getLivePrice(leg, panel = null) {
                if (panel && panel.exit_time && leg.exit_price !== null && leg.exit_price !== undefined) {
                    return parseFloat(leg.exit_price);
                }
                if (leg.instrument_key && this.livePrices[leg.instrument_key]) {
                    return this.livePrices[leg.instrument_key];
                }
                return leg.entry_price || 0; // fallback to entry if live not available
            },

            getDiffPts(leg, panel = null) {
                let live = this.getLivePrice(leg, panel);
                let entry = parseFloat(leg.entry_price) || 0;
                if (entry === 0) return 0;
                return live - entry;
            },

            getChangePct(leg, panel = null) {
                let diff = this.getDiffPts(leg, panel);
                let entry = parseFloat(leg.entry_price) || 0;
                if (entry === 0) return 0;
                return (diff / entry) * 100;
            },

            isChangeAlert(leg, panel = null) {
                let entry = parseFloat(leg.entry_price) || 0;
                if (entry === 0) return false;
                let pct = this.getChangePct(leg, panel);
                
                if (leg.side === 'Sell') {
                    // For Sell: price increasing by +50% or more is a loss (going against us)
                    return pct >= 50;
                } else {
                    // For Buy: price dropping by -50% or worse is a loss (going against us)
                    return pct <= -50;
                }
            },

            getAlertLegsCount(panel) {
                if (!panel || !panel.legs || panel.legs.length === 0) return 0;
                return panel.legs.filter(leg => this.isChangeAlert(leg, panel)).length;
            },

            calculateLegPnL(leg, panel = null) {
                let diff = this.getDiffPts(leg, panel);
                let qty = parseInt(leg.quantity) || 0;
                // If Sell, diff is reversed (lower price = profit)
                if (leg.side === 'Sell') {
                    return (diff * -1) * qty;
                }
                // If Buy
                return diff * qty;
            },

            calculatePanelPnL(panel) {
                return panel.legs.reduce((total, leg) => total + this.calculateLegPnL(leg, panel), 0);
            },

            formatPrice(val) {
                return parseFloat(val).toFixed(2);
            },

            formatCurrency(val) {
                let formatted = parseFloat(val).toFixed(2);
                return formatted > 0 ? '+₹' + formatted : '₹' + formatted;
            },

            // WebSocket Integration
            async initProtobuf() {
                try {
                    this.protobufRoot = await protobuf.load('/MarketDataFeed_v3.proto');
                    console.log('Protobuf initialized');
                } catch (e) {
                    console.error('Error loading protobuf:', e);
                }
            },

            async connectWebsocket() {
                try {
                    const authResponse = await axios.get('/trading-journal/ws-url');
                    const wsUrl = authResponse.data.data.authorizedRedirectUri;

                    this.socket = new WebSocket(wsUrl);
                    this.socket.binaryType = "arraybuffer";

                    this.socket.onopen = () => {
                        this.wsConnected = true;
                        this.subscribeToInstruments();
                    };

                    this.socket.onclose = () => {
                        this.wsConnected = false;
                        setTimeout(() => this.connectWebsocket(), 5000); // Reconnect
                    };

                    this.socket.onmessage = (event) => {
                        if (typeof event.data === 'string') {
                            console.log('WS Text:', event.data);
                        } else {
                            this.decodeProtobuf(event.data);
                        }
                    };

                } catch (error) {
                    console.error('WebSocket connection error:', error);
                }
            },

            subscribeToInstruments() {
                if (!this.socket || this.socket.readyState !== WebSocket.OPEN) return;

                // Collect all unique instrument keys
                const keys = new Set();
                this.panels.forEach(panel => {
                    panel.legs.forEach(leg => {
                        if (leg.instrument_key) keys.add(leg.instrument_key);
                    });
                });

                if (keys.size === 0) return;

                const data = {
                    guid: "someguid",
                    method: "sub",
                    data: {
                        mode: "full",
                        instrumentKeys: Array.from(keys)
                    }
                };

                this.socket.send(new TextEncoder().encode(JSON.stringify(data)));
            },

            decodeProtobuf(buffer) {
                if (!this.protobufRoot) return;

                try {
                    let arr = new Uint8Array(buffer);
                    if (arr.length > 0 && arr[0] === 123) { // '{' character
                        console.log('WS JSON message:', new TextDecoder().decode(arr));
                        return;
                    }

                    let FeedResponse = this.protobufRoot.lookupType("com.upstox.marketdatafeederv3udapi.rpc.proto.FeedResponse");
                    let message = FeedResponse.decode(arr);
                    let obj = FeedResponse.toObject(message, { enums: String, bytes: String });

                    if (obj.feeds) {
                        let updated = false;
                        for (const [key, feed] of Object.entries(obj.feeds)) {
                            let ltp = null;
                            if (feed.fullFeed && feed.fullFeed.marketFF && feed.fullFeed.marketFF.ltpc) {
                                ltp = feed.fullFeed.marketFF.ltpc.ltp;
                            } else if (feed.fullFeed && feed.fullFeed.indexFF && feed.fullFeed.indexFF.ltpc) {
                                ltp = feed.fullFeed.indexFF.ltpc.ltp;
                            } else if (feed.ltpc) {
                                ltp = feed.ltpc.ltp;
                            }

                            if (ltp !== null) {
                                this.livePrices[key] = ltp;
                                updated = true;
                            }
                        }
                        if (updated) {
                            // Trigger reactivity just in case
                            this.livePrices = { ...this.livePrices };
                        }
                    }
                } catch (e) {
                    console.warn('Protobuf decode error:', e);
                }
            }
        }));
    });
</script>
</body>
</html>
