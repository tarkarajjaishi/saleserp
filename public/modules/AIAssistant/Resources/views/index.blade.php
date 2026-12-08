@extends('backend.layout.main')

@section('content')
@php
    $agents = $agents ?? collect();
    $initialGrouped = $initialGrouped ?? [];
@endphp
<style>
.ai-layout { display: flex; height: calc(100vh - 135px); min-height: 680px; max-height: 920px; border: 1px solid #e4e6fc; border-radius: 7px; overflow: hidden; background: #fff; position: relative; }
.ai-sidebar { width: 280px; border-right: 1px solid #e4e6fc; background: #fafbfc; display: flex; flex-direction: column; z-index: 10; }
.ai-main { flex: 1; display: flex; flex-direction: column; position: relative; min-width: 0; }

/* Sidebar Tabs */
.ai-sidebar-nav {
    display: flex;
    border-bottom: 1px solid #e4e6fc;
    background: #f4f6f9;
}
.ai-sidebar-nav-tab {
    flex: 1;
    text-align: center;
    padding: 12px 10px;
    font-size: 0.85rem;
    font-weight: 600;
    color: #6c757d;
    background: none;
    border: none;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
}
.ai-sidebar-nav-tab:hover {
    color: #5643d2;
    background: #eef0f8;
}
.ai-sidebar-nav-tab.active {
    color: #5643d2;
    background: #fff;
    border-bottom: 2px solid #5643d2;
}

/* Agents List */
.ai-agents-section {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    padding: 12px 12px 0;
}
#aiAgentsList {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    padding-bottom: 10px;
    scrollbar-width: thin;
}
.ai-sidebar-manage-footer {
    flex: 0 0 auto;
    margin: auto -12px 0;
    padding: 10px 12px 12px;
    border-top: 1px solid #e4e6fc;
    background: #fff;
}
.ai-sidebar-manage-btn {
    width: 100%;
    min-height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 1px solid #ddd7f2;
    border-radius: 7px;
    background: #faf9fe;
    color: #6b4fba;
    font-size: .82rem;
    font-weight: 600;
    cursor: pointer;
    transition: all .15s ease;
}
.ai-sidebar-manage-btn:hover,
.ai-sidebar-manage-btn:focus {
    background: #f1edfb;
    border-color: #9a82d9;
    color: #563a9a;
    outline: none;
}
.ai-agent-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 8px;
    margin-bottom: 8px;
    background: #fff;
    border: 1px solid #e4e6fc;
    cursor: pointer;
    transition: all 0.2s ease;
    position: relative;
}
.ai-agent-card:hover {
    border-color: #5643d2;
    background: #fbfaff;
    transform: translateY(-1px);
    box-shadow: 0 2px 5px rgba(0,0,0,0.04);
}
.ai-agent-card.active {
    border-color: #5643d2;
    background: #f3f0fb;
    box-shadow: 0 1px 3px rgba(124, 92, 196, 0.15);
}
.ai-agent-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.85rem;
    color: #fff;
    background: #5643d2;
    flex-shrink: 0;
}
.ai-agent-info {
    flex: 1;
    min-width: 0;
}
.ai-agent-name-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
}
.ai-agent-name {
    font-size: 0.9rem;
    font-weight: 600;
    color: #333;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ai-agent-dept {
    font-size: 0.75rem;
    color: #6c757d;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ai-status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #28a745;
    display: inline-block;
    flex-shrink: 0;
}
.ai-status-dot.inactive {
    background: #adb5bd;
}

/* History List */
.ai-history-header { padding: 12px 15px; border-bottom: 1px solid #e4e6fc; display: flex; justify-content: space-between; align-items: center; }
.ai-history-list { flex: 1; overflow-y: auto; padding: 10px; }
.ai-history-item { padding: 10px 14px; cursor: pointer; border-radius: 6px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center; font-size: 0.88rem; color: #444; border: 1px solid transparent; background: #fff; }
.ai-history-item:hover { background: #f0f0f0; border-color: #e4e6fc; }
.ai-history-item.active { background: #e3eaef; font-weight: 500; border-color: #d1dfeb; }
.ai-history-item-title { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; flex: 1; }
.ai-history-item-delete { color: #dc3545; cursor: pointer; padding: 4px 6px; border: none; background: none; border-radius: 3px; display: flex; align-items: center; justify-content: center; }
.ai-history-item-delete:hover { background: #f8d7da; }
.ai-history-load-more { text-align: center; padding: 10px; margin-top: 5px; cursor: pointer; color: #007bff; font-size: 0.88rem; }
.ai-history-load-more:hover { text-decoration: underline; }

/* Conversation Header */
.ai-chat-header { padding: 10px 18px; border-bottom: 1px solid #e4e6fc; display: flex; align-items: center; justify-content: space-between; background: #fff; min-height: 60px; gap: 12px; }
.ai-header-agent-bar { display: flex; align-items: center; gap: 12px; flex: 1; min-width: 0; }
.ai-header-avatar { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.95rem; color: #fff; background: #5643d2; flex-shrink: 0; }
.ai-header-meta { flex: 1; min-width: 0; }
.ai-header-title-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.ai-header-name { font-size: 1.05rem; font-weight: 700; color: #212529; margin: 0; }
.ai-dept-badge { font-size: 0.72rem; font-weight: 600; padding: 2px 8px; border-radius: 12px; background: #eef0f8; color: #555; text-transform: uppercase; letter-spacing: 0.3px; }
.ai-header-subtitle { font-size: 0.78rem; color: #6c757d; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.ai-drawer-btn { background: none; border: none; font-size: 1.5rem; cursor: pointer; margin-right: 12px; display: none; padding: 0; color: #333; }
.ai-chat-area { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding: 18px 22px 24px; background: #fff; }

.ai-message { margin-bottom: 20px; display: flex; flex-direction: column; }
.ai-message-user { align-items: flex-end; }
.ai-message-assistant { align-items: flex-start; }
.ai-bubble { padding: 12px 18px; max-width: 85%; border-radius: 10px; font-size: 0.95rem; line-height: 1.5; white-space: pre-wrap; word-break: break-word; }
.ai-message-user .ai-bubble { background: #5643d2; color: #fff; border-bottom-right-radius: 2px; }
.ai-message-assistant .ai-bubble { background: #f4f6f9; color: #333; border: 1px solid #e4e6fc; border-bottom-left-radius: 2px; }

.ai-structured-content { margin-top: 15px; width: 100%; }
.ai-structured-content h5 { font-size: 1rem; font-weight: 600; margin-bottom: 10px; }

.ai-cards-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-bottom: 15px; }
.ai-card { background: #fff; border: 1px solid #e4e6fc; padding: 12px; border-radius: 5px; text-align: center; }
.ai-card-title { font-size: 0.8rem; color: #6c757d; margin-bottom: 5px; text-transform: uppercase; }
.ai-card-value { font-size: 1.2rem; font-weight: 700; color: #333; }

.ai-table-wrapper { overflow-x: auto; margin-bottom: 15px; border: 1px solid #e4e6fc; border-radius: 5px; }
.ai-table { width: 100%; border-collapse: collapse; margin: 0; font-size: 0.9rem; }
.ai-table th, .ai-table td { padding: 8px 12px; border-bottom: 1px solid #e4e6fc; text-align: left; }
.ai-table th { background: #f9f9f9; font-weight: 600; color: #555; }
.ai-table tr:last-child td { border-bottom: none; }

.ai-warning { background: #fff3cd; color: #856404; padding: 12px; border-radius: 5px; margin-bottom: 15px; border-left: 4px solid #ffeeba; font-size: 0.9rem; display: flex; gap: 10px; align-items: flex-start; }
.ai-error { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 5px; margin-bottom: 15px; border-left: 4px solid #f5c6cb; font-size: 0.9rem; display: flex; gap: 10px; align-items: flex-start; }

.ai-link { margin-top: 10px; }
.ai-link a { display: inline-flex; align-items: center; gap: 5px; background: #e3eaef; color: #212529; padding: 6px 12px; border-radius: 4px; text-decoration: none; font-size: 0.85rem; font-weight: 500; }
.ai-link a:hover { background: #d1dfeb; }

.ai-composer { flex: 0 0 auto; padding: 10px 18px 12px; border-top: 1px solid #e4e6fc; background: #fff; box-shadow: 0 -4px 14px rgba(43, 35, 75, 0.025); }
.ai-composer-form { display: flex; gap: 10px; align-items: flex-end; position: relative; }
.ai-composer-textarea { flex: 1; resize: none; border-radius: 20px; padding: 12px 45px 12px 15px; border: 1px solid #ced4da; outline: none; height: 48px; min-height: 48px; max-height: 150px; font-family: inherit; font-size: 0.95rem; overflow-y: auto; background: #f9f9f9; }
.ai-composer-textarea:focus { border-color: #5643d2; background: #fff; box-shadow: 0 0 0 0.2rem rgba(124, 92, 196, 0.25); }
.ai-composer-textarea:disabled { background: #e9ecef; cursor: not-allowed; }
.ai-composer-btn { position: absolute; right: 8px; bottom: 8px; border-radius: 50%; width: 32px; height: 32px; padding: 0; display: flex; align-items: center; justify-content: center; border: none; background: #5643d2; color: white; cursor: pointer; transition: background 0.2s; }
.ai-composer-btn:hover:not(:disabled) { background: #5a428c; }
.ai-composer-btn:disabled { background: #adb5bd; cursor: not-allowed; }

.ai-chips-bar { display: flex; flex-wrap: nowrap; justify-content: flex-start; gap: 8px; width: 100%; overflow-x: auto; overflow-y: hidden; padding: 0 0 7px; margin: 0 0 6px; scrollbar-width: thin; -webkit-overflow-scrolling: touch; scroll-behavior: smooth; }
.ai-chips-bar::-webkit-scrollbar { height: 4px; }
.ai-chips-bar::-webkit-scrollbar-thumb { background: #d1dfeb; border-radius: 4px; }
.ai-chip { display: inline-flex; align-items: center; gap: 6px; background: #f4f6f9; color: #495057; border: 1px solid #e4e6fc; border-radius: 16px; padding: 4px 12px; font-size: 0.82rem; font-weight: 500; cursor: pointer; white-space: nowrap; transition: all 0.15s ease; user-select: none; }
.ai-chip:hover { background: #5643d2; color: #fff; border-color: #5643d2; transform: translateY(-1px); }
.ai-chip:focus { outline: none; box-shadow: 0 0 0 2px rgba(124, 92, 196, 0.35); }

.ai-specialist-tabs { display: flex; gap: 8px; overflow-x: auto; margin-bottom: 20px; padding: 4px 2px; justify-content: center; flex-wrap: wrap; }
.ai-specialist-tab { padding: 6px 14px; border-radius: 20px; border: 1px solid #e4e6fc; background: #fff; color: #555; font-size: 0.85rem; font-weight: 500; cursor: pointer; transition: all 0.2s ease; }
.ai-specialist-tab:hover { border-color: #5643d2; color: #5643d2; }
.ai-specialist-tab.active { background: #5643d2; color: #fff; border-color: #5643d2; }

.ai-empty-state { text-align: center; margin: 18px auto 0; color: #6c757d; max-width: 660px; }
.ai-empty-state h3 { color: #2f3137; margin-bottom: 6px; font-size: 1.15rem; font-weight: 600; }
.ai-empty-state p { margin: 0 auto 10px; font-size: 0.88rem; max-width: 620px; }
.ai-suggestions-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; max-width: 900px; margin: 0 auto; text-align: left; }
.ai-suggestion-group { background: #fdfdfe; border: 1px solid #e4e6fc; border-radius: 8px; padding: 12px; }
.ai-suggestion-group h5 { font-size: 0.85rem; font-weight: 700; color: #495057; margin-bottom: 10px; border-bottom: 1px solid #eef0f8; padding-bottom: 6px; text-transform: uppercase; letter-spacing: 0.3px; }
.ai-suggestion-btn { width: 100%; text-align: left; background: #fff; border: 1px solid #e4e6fc; padding: 8px 12px; border-radius: 6px; cursor: pointer; transition: all 0.2s; color: #444; font-size: 0.88rem; margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center; }
.ai-suggestion-btn:hover { border-color: #5643d2; background: #f8f6fd; color: #5643d2; transform: translateY(-1px); box-shadow: 0 2px 4px rgba(0,0,0,0.05); }

/* Insights Feed */
.ai-insights-container { flex: 0 0 auto; background: #fcfcfe; border-bottom: 1px solid #e4e6fc; padding: 8px 16px 9px; transition: all 0.3s ease; }
.ai-insights-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; }
.ai-insights-title { font-size: 0.85rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #495057; display: flex; align-items: center; gap: 6px; }
.ai-insights-badge-count { background: #e4e6fc; color: #495057; border-radius: 12px; padding: 1px 7px; font-size: 0.75rem; font-weight: 600; }
.ai-insights-cards { display: flex; gap: 10px; overflow-x: auto; overflow-y: hidden; padding-bottom: 4px; scrollbar-width: thin; }
.ai-insights-cards::-webkit-scrollbar { height: 4px; }
.ai-insights-cards::-webkit-scrollbar-thumb { background: #d1dfeb; border-radius: 4px; }
.ai-insight-card { flex: 0 0 255px; min-height: 96px; max-height: 118px; overflow: hidden; background: #fff; border: 1px solid #e4e6fc; border-radius: 6px; padding: 8px 10px; display: flex; flex-direction: column; transition: transform 0.15s ease, box-shadow 0.15s ease; }
.ai-insight-card:hover { transform: translateY(-2px); box-shadow: 0 3px 6px rgba(0,0,0,0.06); }
.ai-insight-card.severity-critical { border-left: 4px solid #dc3545; }
.ai-insight-card.severity-warning { border-left: 4px solid #ffc107; }
.ai-insight-card.severity-attention { border-left: 4px solid #17a2b8; }
.ai-insight-card.severity-info { border-left: 4px solid #6c757d; }

.ai-insight-card-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; }
.ai-insight-severity-badge { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; padding: 2px 6px; border-radius: 4px; }
.severity-badge-critical { background: #f8d7da; color: #721c24; }
.severity-badge-warning { background: #fff3cd; color: #856404; }
.severity-badge-attention { background: #d1ecf1; color: #0c5460; }
.severity-badge-info { background: #e2e3e5; color: #383d41; }
.ai-insight-specialist-badge { font-size: 0.72rem; color: #6c757d; }
.ai-insight-headline { font-size: 0.8rem; font-weight: 600; color: #212529; margin-bottom: 3px; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ai-insight-summary { font-size: 0.76rem; color: #555; margin-bottom: 5px; line-height: 1.3; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.ai-insight-metric { font-size: 0.8rem; font-weight: 600; color: #333; margin-bottom: 8px; }
.ai-insight-action-btn { align-self: flex-start; background: transparent; color: #6b4fba; border: none; padding: 1px 0; font-size: 0.72rem; font-weight: 600; cursor: pointer; transition: color 0.15s ease; }
.ai-insight-action-btn:hover { background: transparent; color: #4d338f; text-decoration: underline; }

@keyframes ai-pulse { 0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.4); } 70% { transform: scale(1.08); box-shadow: 0 0 0 8px rgba(220, 53, 69, 0); } 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); } }

.ai-overlay { display: none; position: absolute; inset: 0; background: rgba(0,0,0,0.4); z-index: 5; }
.ai-loading-indicator { display: flex; align-items: center; gap: 8px; padding: 10px 15px; color: #6c757d; font-style: italic; font-size: 0.9rem; }
.ai-spinner { width: 16px; height: 16px; border: 2px solid #ced4da; border-top-color: #5643d2; border-radius: 50%; animation: ai-spin 1s linear infinite; }
@keyframes ai-spin { to { transform: rotate(360deg); } }

@media (max-width: 768px) {
    .ai-layout { height: calc(100vh - 80px); }
    .ai-sidebar { position: absolute; left: -280px; width: 280px; height: 100%; transition: left 0.3s ease; box-shadow: 2px 0 8px rgba(0,0,0,0.1); }
    .ai-sidebar.open { left: 0; }
    .ai-overlay.open { display: block; }
    .ai-drawer-btn { display: block; }
    .ai-bubble { max-width: 95%; }
}

/* Keep SalePro's global theme customizer from floating over the assistant workspace. */
#open-customizer { display: none !important; }

@media (min-width: 1200px) {
    .ai-sidebar { width: 270px; }
}

@media (max-width: 991.98px) {
    .ai-layout { min-height: 650px; }
    .ai-header-subtitle { display: none; }
}

@media (prefers-reduced-motion: reduce) {
    .ai-sidebar { transition: none; }
    .ai-suggestion-btn:hover { transform: none; box-shadow: none; }
    .ai-spinner { animation-duration: 2s; }
}

.ai-sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }

/* RTL Support */
[dir="rtl"] .ai-sidebar { border-right: none; border-left: 1px solid #e4e6fc; }
[dir="rtl"] .ai-drawer-btn { margin-right: 0; margin-left: 12px; }
[dir="rtl"] .ai-composer-btn { right: auto; left: 8px; }
[dir="rtl"] .ai-composer-textarea { padding: 12px 15px 12px 45px; }
[dir="rtl"] .ai-suggestion-btn { text-align: right; }
[dir="rtl"] .ai-table th, [dir="rtl"] .ai-table td { text-align: right; }
[dir="rtl"] .ai-warning { border-left: none; border-right: 4px solid #ffeeba; }
[dir="rtl"] .ai-error { border-left: none; border-right: 4px solid #f5c6cb; }
[dir="rtl"] .ai-message-user .ai-bubble { border-bottom-right-radius: 10px; border-bottom-left-radius: 2px; }
[dir="rtl"] .ai-message-assistant .ai-bubble { border-bottom-left-radius: 10px; border-bottom-right-radius: 2px; }
@media (max-width: 768px) {
    [dir="rtl"] .ai-sidebar { left: auto; right: -280px; transition: right 0.3s ease; box-shadow: -2px 0 8px rgba(0,0,0,0.1); }
    [dir="rtl"] .ai-sidebar.open { left: auto; right: 0; }
}
</style>

<section>
    <div class="container-fluid">
        <div class="card">
            <div class="card-body p-0">
                <div class="ai-layout">
                    
                    <!-- Overlay for mobile drawer -->
                    <div class="ai-overlay" id="aiOverlay" aria-hidden="true"></div>

                    <!-- Sidebar (Agents & History) -->
                    <aside class="ai-sidebar" id="aiSidebar" aria-label="{{ __('db.ai_assistant_conversation_history') }}">
                        <div class="ai-sidebar-nav" role="tablist">
                            <button type="button" class="ai-sidebar-nav-tab active" id="aiTabAgentsBtn" data-tab="agents" role="tab" aria-selected="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                                <span>{{ __('db.ai_assistant_your_agents') }}</span>
                            </button>
                            <button type="button" class="ai-sidebar-nav-tab" id="aiTabHistoryBtn" data-tab="history" role="tab" aria-selected="false">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                                <span>{{ __('db.ai_assistant_history') }}</span>
                            </button>
                        </div>

                        <!-- Agents Panel -->
                        <div class="ai-agents-section" id="aiAgentsPanel" role="tabpanel">
                            <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                                <span class="text-muted" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">{{ __('db.ai_assistant_active_personas') }}</span>
                            </div>
                            <div id="aiAgentsList" role="list">
                                @forelse($agents ?? [] as $agent)
                                    <div class="ai-agent-card {{ $loop->first ? 'active' : '' }}" data-agent-id="{{ $agent->id }}" data-capability="{{ $agent->capability_key }}" data-agent-name="{{ $agent->name }}" data-agent-avatar="{{ $agent->avatar }}" data-agent-dept="{{ $agent->department }}" data-agent-desc="{{ $agent->description }}" role="listitem" tabindex="0">
                                        <div class="ai-agent-avatar">{{ $agent->initials }}</div>
                                        <div class="ai-agent-info">
                                            <div class="ai-agent-name-row">
                                                <span class="ai-agent-name">{{ $agent->name }}</span>
                                                <span class="ai-status-dot" title="{{ __('db.ai_assistant_active') }}"></span>
                                            </div>
                                            <div class="ai-agent-dept">{{ $agent->department }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-muted text-center py-4" style="font-size: 0.85rem;">{{ __('db.ai_assistant_no_active_agents') }}</div>
                                @endforelse
                            </div>
                            @if(($canManageAgents ?? false) || ($canManageProviders ?? false))
                                <div class="ai-sidebar-manage-footer">
                                    <button type="button" id="aiManageAgentsBtn" class="ai-sidebar-manage-btn" title="{{ __('db.ai_assistant_manage_personas') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c0 .66.39 1.26 1 1.51.16.07.33.1.51.1H21a2 2 0 1 1 0 4h-.09c-.66 0-1.26.39-1.51 1z"></path></svg>
                                        <span>{{ __('db.ai_assistant_manage_ai') }}</span>
                                    </button>
                                </div>
                            @endif
                        </div>

                        <!-- History Panel -->
                        <div id="aiHistoryPanel" style="display: none; flex: 1; flex-direction: column; overflow: hidden;" role="tabpanel">
                            <div class="ai-history-header">
                                <h5 class="m-0" style="font-size: 0.95rem; font-weight: 600;">{{ __('db.ai_assistant_history') }}</h5>
                                <button id="aiNewChatBtn" class="btn btn-sm btn-outline-primary d-flex align-items-center gap-1" aria-label="{{ __('db.ai_assistant_new_conversation') }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                    {{ __('db.ai_assistant_new') }}
                                </button>
                            </div>
                            <div class="ai-history-list" id="aiHistoryList" role="list" aria-label="{{ __('db.ai_assistant_conversation_history') }}">
                                <!-- History items injected here -->
                            </div>
                        </div>
                    </aside>

                    <!-- Main Chat Panel -->
                    <main class="ai-main">
                        <div class="ai-chat-header">
                            <button class="ai-drawer-btn" id="aiDrawerBtn" aria-label="{{ __('db.ai_assistant_open_history') }}" aria-expanded="false" aria-controls="aiSidebar">
                                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
                            </button>

                            <!-- Dynamic Agent Header -->
                            <div class="ai-header-agent-bar" id="aiHeaderAgentBar">
                                <div class="ai-header-avatar" id="aiHeaderAvatar">{{ optional($agents->first())->initials ?: 'AI' }}</div>
                                <div class="ai-header-meta">
                                    <div class="ai-header-title-row">
                                        <h2 class="ai-header-name" id="aiHeaderName">{{ optional($agents->first())->name ?: __('db.ai_assistant') }}</h2>
                                        <span class="ai-dept-badge" id="aiHeaderDeptBadge">{{ optional($agents->first())->department }}</span>
                                        <span class="badge" style="font-size: 0.7rem; font-weight: 500; background: #e8f5e9; color: #2e7d32; border: 1px solid #c8e6c9;">{{ __('db.ai_assistant_ready') }}</span>
                                    </div>
                                    <p class="ai-header-subtitle" id="aiHeaderDesc">{{ optional($agents->first())->description ?: __('db.ai_assistant_specialist_ready') }}</p>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-2">
                                <button id="aiHeaderNewChatBtn" class="btn btn-sm btn-outline-primary d-flex align-items-center gap-1" title="{{ __('db.ai_assistant_start_new_chat') }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                    <span class="d-none d-sm-inline">{{ __('db.ai_assistant_start_new_chat') }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Phase 2 Proactive Insights Feed Container -->
                        <div class="ai-insights-container" id="aiInsightsContainer" style="display: none;">
                            <div class="ai-insights-header">
                                <div class="ai-insights-title">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#5643d2" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                                    <span>{{ __('db.ai_assistant_needs_attention') }}</span>
                                    <span class="ai-insights-badge-count" id="aiInsightsCount">0</span>
                                </div>
                                <button type="button" id="aiInsightsRefreshBtn" class="btn btn-sm btn-link text-muted p-0" title="{{ __('db.ai_assistant_refresh_insights') }}" style="font-size: 0.75rem; text-decoration: none;">{{ __('db.ai_assistant_refresh') }}</button>
                            </div>
                            <div class="ai-insights-cards" id="aiInsightsCards"></div>
                        </div>
                        
                        <!-- Accessible Live Region for Screen Readers -->
                        <div id="aiAriaLive" class="ai-sr-only" aria-live="polite" aria-atomic="true"></div>

                        <div class="ai-chat-area" id="aiChatArea" role="log" aria-live="polite">
                            <!-- Empty State & Suggestions -->
                            <div class="ai-empty-state" id="aiEmptyState">
                                @if($agents->isEmpty())
                                    <div class="text-center py-5">
                                        <div style="font-size: 3rem; color: #adb5bd; margin-bottom: 15px;">
                                            <i class="{{ ($canManageAgents ?? false) ? 'dripicons-user-group' : 'dripicons-lock' }}"></i>
                                        </div>
                                        <h3 id="aiEmptyGreeting">{{ ($canManageAgents ?? false) ? __('db.ai_assistant_configure_team') : __('db.ai_assistant_no_assistants_available') }}</h3>
                                        <p id="aiEmptySubtitle" class="text-muted mb-4">{{ ($canManageAgents ?? false) ? __('db.ai_assistant_no_assistants_admin_help') : __('db.ai_assistant_no_assistants_user_help') }}</p>
                                        @if($canManageAgents ?? false)
                                            <button type="button" class="btn btn-primary px-4 py-2" id="aiEmptyStateManageBtn" onclick="openModal('aiManageAgentsModal')">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                                                {{ __('db.ai_assistant_manage_agents') }}
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <div class="ai-empty-welcome">
                                        <h3 id="aiEmptyGreeting">{{ __('db.ai_assistant_ask_question') }}</h3>
                                        <p class="ai-sr-only">{{ __('db.ai_assistant_intro') }}</p>
                                        <p id="aiEmptySubtitle">{{ optional($agents->first())->description ?: __('db.ai_assistant_specialist_ready') }}</p>
                                    </div>
                                @endif
                            </div>
                            
                            <div id="aiTranscript"></div>
                            
                            <div id="aiLoading" class="ai-loading-indicator" style="display: none;" aria-hidden="true">
                                <div class="ai-spinner"></div>
                                <span>{{ __('db.ai_assistant_generating') }}</span>
                            </div>
                        </div>

                        <!-- Fixed Composer -->
                        <div class="ai-composer">
                            <div class="ai-chips-bar" id="aiChipsBar" role="toolbar" aria-label="{{ __('db.ai_assistant_suggested_prompts') }}"></div>
                            <form id="aiPromptForm" class="ai-composer-form">
                                <label for="aiPromptInput" class="ai-sr-only">{{ __('db.ai_assistant_message_label') }}</label>
                                <textarea id="aiPromptInput" class="ai-composer-textarea" placeholder="{{ __('db.ai_assistant_prompt_placeholder') }}" maxlength="500" required aria-required="true" aria-label="{{ __('db.ai_assistant_message_text') }}"></textarea>
                                <button type="submit" id="aiSubmitBtn" class="ai-composer-btn" aria-label="{{ __('db.ai_assistant_send_message') }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                                </button>
                            </form>
                            <div style="text-align: center; font-size: 0.75rem; color: #999; margin-top: 5px;">{{ __('db.ai_assistant_composer_help') }}</div>
                        </div>
                    </main>
                </div>
            </div>
        </div>
    </div>
</section>

@if(($canManageAgents ?? false) || ($canManageProviders ?? false))
<!-- AI Management Modal -->
<div class="modal fade" id="aiManageAgentsModal" tabindex="-1" role="dialog" aria-labelledby="aiManageAgentsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header d-flex justify-content-between align-items-center">
                <h5 class="modal-title font-weight-bold" id="aiManageAgentsModalTitle">{{ __('db.ai_assistant_manage_ai') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('db.ai_assistant_close') }}" onclick="closeModal('aiManageAgentsModal')">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                @if($canManageAgents ?? false)
                    <div class="alert alert-info py-2 px-3 mb-3" style="font-size: 0.85rem;">
                        {{ __('db.ai_assistant_configure_personas_help') }}
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="m-0 font-weight-bold">{{ __('db.ai_assistant_configured_staff') }}</h6>
                        <button type="button" class="btn btn-sm btn-primary" id="aiOpenCreateModalFromManageBtn">+ {{ __('db.ai_assistant_create_agent') }}</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0" id="aiAgentsTable" style="font-size: 0.88rem;">
                            <thead class="thead-light">
                                <tr>
                                    <th style="width: 50px;">{{ __('db.ai_assistant_avatar') }}</th>
                                    <th>{{ __('db.ai_assistant_name') }}</th>
                                    <th>{{ __('db.ai_assistant_department') }}</th>
                                    <th>{{ __('db.ai_assistant_status') }}</th>
                                    <th style="width: 140px;" class="text-right">{{ __('db.ai_assistant_actions') }}</th>
                                </tr>
                            </thead>
                            <tbody id="aiAgentsTableBody"></tbody>
                        </table>
                    </div>
                @endif

                @if($canManageProviders ?? false)
                    <div class="{{ ($canManageAgents ?? false) ? 'mt-4 pt-4 border-top' : '' }}" id="aiProviderSettingsSection">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <h6 class="m-0 font-weight-bold">{{ __('db.ai_assistant_provider_settings') }}</h6>
                                <small class="text-muted">{{ __('db.ai_assistant_provider_help') }}</small>
                            </div>
                            <span class="badge badge-light border" id="aiProviderStatusBadge">{{ __('db.ai_assistant_loading') }}</span>
                        </div>
                        <div id="aiProviderSettingsError" class="alert alert-danger py-2 px-3 mb-3" style="display:none; font-size:.85rem;"></div>
                        <div id="aiProviderSettingsSuccess" class="alert alert-success py-2 px-3 mb-3" style="display:none; font-size:.85rem;"></div>
                        <form id="aiProviderSettingsForm">
                            <div class="form-row">
                                <div class="form-group col-md-4">
                                    <label for="aiProviderName" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_provider') }}</label>
                                    <select id="aiProviderName" class="form-control" disabled>
                                        <option value="openai">OpenAI</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-8">
                                    <label for="aiProviderModel" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_model') }} <span class="text-danger">*</span></label>
                                    <input type="text" id="aiProviderModel" class="form-control" maxlength="191" autocomplete="off" required placeholder="{{ __('db.ai_assistant_model_placeholder') }}">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="aiProviderApiKey" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_api_key') }}</label>
                                <input type="password" id="aiProviderApiKey" class="form-control" maxlength="4096" autocomplete="new-password" placeholder="{{ __('db.ai_assistant_api_key_placeholder') }}">
                                <small class="form-text text-muted" id="aiProviderKeyHelp">{{ __('db.ai_assistant_api_key_help') }}</small>
                            </div>
                            <div class="form-check mb-3">
                                <input type="checkbox" class="form-check-input" id="aiProviderEnabled">
                                <label class="form-check-label" for="aiProviderEnabled">{{ __('db.ai_assistant_enable_provider') }}</label>
                            </div>
                            <div class="d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary btn-sm" id="aiProviderSaveBtn">{{ __('db.ai_assistant_save_provider') }}</button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" onclick="closeModal('aiManageAgentsModal')">{{ __('db.ai_assistant_close') }}</button>
            </div>
        </div>
    </div>
</div>

@if($canManageAgents ?? false)
<!-- Create Agent Modal -->
<div class="modal fade" id="aiCreateAgentModal" tabindex="-1" role="dialog" aria-labelledby="aiCreateAgentModalTitle" aria-hidden="true">
    <div class="modal-dialog" role="document"><div class="modal-content">
        <form id="aiCreateAgentForm" method="POST" action="{{ route('ai-assistant.agents.store') }}">@csrf
            <div class="modal-header d-flex justify-content-between align-items-center"><h5 class="modal-title font-weight-bold" id="aiCreateAgentModalTitle">{{ __('db.ai_assistant_create_agent') }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="{{ __('db.ai_assistant_close') }}" onclick="closeModal('aiCreateAgentModal')"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body">
                <div id="aiCreateAgentError" class="alert alert-danger py-2 px-3 mb-3" style="display:none;font-size:.85rem;"></div>
                <div class="form-group mb-3"><label for="aiNewAgentName" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_agent_name') }} <span class="text-danger">*</span></label><input type="text" id="aiNewAgentName" name="name" class="form-control" placeholder="{{ __('db.ai_assistant_agent_name_placeholder') }}" required maxlength="100"></div>
                <div class="form-group mb-3"><label for="aiNewAgentCapability" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_capability_profile') }} <span class="text-danger">*</span></label><select id="aiNewAgentCapability" name="capability_key" class="form-control" required>@foreach($businessCapabilities ?? [] as $key => $cap)<option value="{{ $key }}">{{ $cap['department'] ?? ucfirst($key) }} ({{ $cap['label'] ?? $key }})</option>@endforeach</select><small class="form-text text-muted" style="font-size:.78rem;">{{ __('db.ai_assistant_capabilities_help') }}</small></div>
                <div class="form-group mb-3"><label for="aiNewAgentAvatar" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_avatar_initials') }}</label><input type="text" id="aiNewAgentAvatar" name="avatar" class="form-control" placeholder="{{ __('db.ai_assistant_avatar_placeholder') }}" maxlength="100"></div>
                <div class="form-group mb-3"><label for="aiNewAgentDesc" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_role_description') }}</label><textarea id="aiNewAgentDesc" name="description" class="form-control" rows="2" placeholder="{{ __('db.ai_assistant_role_description_placeholder') }}" maxlength="255"></textarea></div>
                <div class="form-check"><input type="checkbox" id="aiNewAgentActive" name="is_enabled" class="form-check-input" value="1" checked><label class="form-check-label" for="aiNewAgentActive" style="font-size:.85rem;">{{ __('db.ai_assistant_active_responder') }}</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" onclick="closeModal('aiCreateAgentModal')">{{ __('db.ai_assistant_cancel') }}</button><button type="submit" id="aiCreateAgentSubmitBtn" class="btn btn-primary btn-sm">{{ __('db.ai_assistant_create_agent') }}</button></div>
        </form>
    </div></div>
</div>

<!-- Edit Agent Modal -->
<div class="modal fade" id="aiEditAgentModal" tabindex="-1" role="dialog" aria-labelledby="aiEditAgentModalTitle" aria-hidden="true">
    <div class="modal-dialog" role="document"><div class="modal-content">
        <form id="aiEditAgentForm" method="POST">@csrf @method('PUT')<input type="hidden" id="aiEditAgentId" name="id">
            <div class="modal-header d-flex justify-content-between align-items-center"><h5 class="modal-title font-weight-bold" id="aiEditAgentModalTitle">{{ __('db.ai_assistant_edit_agent') }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="{{ __('db.ai_assistant_close') }}" onclick="closeModal('aiEditAgentModal')"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body">
                <div id="aiEditAgentError" class="alert alert-danger py-2 px-3 mb-3" style="display:none;font-size:.85rem;"></div>
                <div class="form-group mb-3"><label for="aiEditAgentName" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_agent_name') }} <span class="text-danger">*</span></label><input type="text" id="aiEditAgentName" name="name" class="form-control" required maxlength="100"></div>
                <div class="form-group mb-3"><label for="aiEditAgentCapability" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_capability_profile') }}</label><select id="aiEditAgentCapability" name="capability_key" class="form-control" required>@foreach($businessCapabilities ?? [] as $key => $cap)<option value="{{ $key }}">{{ $cap['department'] ?? ucfirst($key) }} ({{ $cap['label'] ?? $key }})</option>@endforeach</select></div>
                <div class="form-group mb-3"><label for="aiEditAgentAvatar" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_avatar_initials') }}</label><input type="text" id="aiEditAgentAvatar" name="avatar" class="form-control" maxlength="100"></div>
                <div class="form-group mb-3"><label for="aiEditAgentDesc" class="font-weight-bold" style="font-size:.85rem;">{{ __('db.ai_assistant_role_description') }}</label><textarea id="aiEditAgentDesc" name="description" class="form-control" rows="2" maxlength="255"></textarea></div>
                <div class="form-check"><input type="checkbox" id="aiEditAgentActive" name="is_enabled" class="form-check-input" value="1"><label class="form-check-label" for="aiEditAgentActive" style="font-size:.85rem;">{{ __('db.ai_assistant_active') }}</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" onclick="closeModal('aiEditAgentModal')">{{ __('db.ai_assistant_cancel') }}</button><button type="submit" id="aiEditAgentSubmitBtn" class="btn btn-primary btn-sm">{{ __('db.ai_assistant_save_changes') }}</button></div>
        </form>
    </div></div>
</div>
@endif
@endif

<!-- SVGs for re-use in JS -->
<template id="aiSvgTrash">
    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
</template>
<template id="aiSvgAlert">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
</template>
<template id="aiSvgLink">
    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
</template>
<template id="aiSvgX">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
</template>

@php
    $asset_prefix = !config('database.connections.saleprosaas_landlord') ? '' : '../../';
@endphp
@php
    $aiRendererPath = public_path($asset_prefix .'js/ai-renderer.js');
    $aiRendererVersion = is_file($aiRendererPath) ? filemtime($aiRendererPath) : null;
    $aiI18n = [
        'assistant' => __('db.ai_assistant'),
        'subtitle' => __('db.ai_assistant_structured_subtitle'),
        'conversation' => __('db.ai_assistant_conversation'),
        'deleteConversation' => __('db.ai_assistant_delete_conversation'),
        'confirmDelete' => __('db.ai_assistant_confirm_delete'),
        'loadMore' => __('db.ai_assistant_load_more'),
        'loadOlder' => __('db.ai_assistant_load_older'),
        'unexpectedError' => __('db.ai_assistant_error_unexpected'),
        'tooManyRequests' => __('db.ai_assistant_error_rate_limit'),
        'sessionExpired' => __('db.ai_assistant_error_session'),
        'serverError' => __('db.ai_assistant_error_server'),
        'networkError' => __('db.ai_assistant_error_network'),
        'conversationLoaded' => __('db.ai_assistant_conversation_loaded'),
        'failedLoadMessages' => __('db.ai_assistant_failed_load_messages'),
        'error' => __('db.ai_assistant_error_title'),
        'loading' => __('db.ai_assistant_loading'),
        'newChatStarted' => __('db.ai_assistant_new_chat_started'),
        'failedDelete' => __('db.ai_assistant_failed_delete'),
        'generating' => __('db.ai_assistant_generating'),
        'responseGenerated' => __('db.ai_assistant_response_generated'),
        'requestBlocked' => __('db.ai_assistant_request_blocked'),
        'restrictedScope' => __('db.ai_assistant_restricted_scope'),
        'permissionDenied' => __('db.ai_assistant_permission_denied'),
        'specialistReady' => __('db.ai_assistant_specialist_ready'),
        'chatWith' => __('db.ai_assistant_chat_with'),
        'specialistPrompt' => __('db.ai_assistant_specialist_prompt'),
        'takeAction' => __('db.ai_assistant_take_action'),
        'active' => __('db.ai_assistant_active'),
        'inactive' => __('db.ai_assistant_inactive'),
        'enable' => __('db.ai_assistant_enable'),
        'disable' => __('db.ai_assistant_disable'),
        'edit' => __('db.ai_assistant_edit'),
        'delete' => __('db.ai_assistant_delete'),
        'deleteAgentConfirm' => __('db.ai_assistant_delete_agent_confirm'),
        'failedToggleAgent' => __('db.ai_assistant_failed_toggle_agent'),
        'statusUpdated' => __('db.ai_assistant_status_updated'),
        'failedDeleteAgent' => __('db.ai_assistant_failed_delete_agent'),
        'agentDeleted' => __('db.ai_assistant_agent_deleted'),
        'validationFailed' => __('db.ai_assistant_validation_failed'),
        'agentCreated' => __('db.ai_assistant_agent_created'),
        'agentUpdated' => __('db.ai_assistant_agent_updated'),
        'close' => __('db.ai_assistant_close'),
        'severityCritical' => __('db.ai_assistant_severity_critical'),
        'severityWarning' => __('db.ai_assistant_severity_warning'),
        'severityAttention' => __('db.ai_assistant_severity_attention'),
        'severityInfo' => __('db.ai_assistant_severity_info'),
        'providerSaved' => __('db.ai_assistant_provider_saved'),
        'providerLoadFailed' => __('db.ai_assistant_provider_load_failed'),
        'providerSaveFailed' => __('db.ai_assistant_provider_save_failed'),
        'providerEnabled' => __('db.ai_assistant_provider_enabled'),
        'providerDisabled' => __('db.ai_assistant_provider_disabled'),
        'providerKeyConfigured' => __('db.ai_assistant_api_key_configured'),
        'providerKeyMissing' => __('db.ai_assistant_api_key_missing'),
    ];
@endphp
<script src="{{ global_asset('js/ai-renderer.js') }}{{ $aiRendererVersion ? '?v='.$aiRendererVersion : '' }}"></script>
<script>
// Modal helper functions for Bootstrap or fallback
let lastFocusedModalTrigger = null;
function openModal(id) {
    lastFocusedModalTrigger = document.activeElement;
    const el = document.getElementById(id);
    if (el) {
        el.removeAttribute('aria-hidden');
    }
    if (window.$ && typeof $('#' + id).modal === 'function') {
        $('#' + id).modal('show');
    } else {
        if (el) {
            el.classList.add('show');
            el.style.display = 'block';
            el.setAttribute('aria-modal', 'true');
            let backdrop = document.getElementById('aiModalBackdrop');
            if (!backdrop) {
                backdrop = document.createElement('div');
                backdrop.id = 'aiModalBackdrop';
                backdrop.className = 'modal-backdrop fade show';
                document.body.appendChild(backdrop);
            }
        }
    }
    setTimeout(() => {
        if (el) {
            const focusable = el.querySelector('input:not([type="hidden"]), select, textarea, button:not([data-dismiss="modal"]):not(.close)');
            if (focusable) focusable.focus();
            else el.focus();
        }
    }, 150);
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) {
        el.setAttribute('aria-hidden', 'true');
    }
    if (window.$ && typeof $('#' + id).modal === 'function') {
        $('#' + id).modal('hide');
    } else {
        if (el) {
            el.classList.remove('show');
            el.style.display = 'none';
            const backdrop = document.getElementById('aiModalBackdrop');
            if (backdrop) backdrop.remove();
        }
    }
    if (lastFocusedModalTrigger && typeof lastFocusedModalTrigger.focus === 'function') {
        lastFocusedModalTrigger.focus();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const apiBase = "{{ route('ai-assistant.conversations.index') }}";
    const agentsApiBase = "{{ route('ai-assistant.agents.index') }}";
    const providersApiBase = "{{ route('ai-assistant.providers.index') }}";
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const i18n = @json($aiI18n);
    const canManageAgents = {{ ($canManageAgents ?? false) ? 'true' : 'false' }};
    const canManageProviders = {{ ($canManageProviders ?? false) ? 'true' : 'false' }};
    
    // UI Elements
    const elements = {
        sidebar: document.getElementById('aiSidebar'),
        overlay: document.getElementById('aiOverlay'),
        drawerBtn: document.getElementById('aiDrawerBtn'),
        historyList: document.getElementById('aiHistoryList'),
        newChatBtn: document.getElementById('aiNewChatBtn'),
        headerNewChatBtn: document.getElementById('aiHeaderNewChatBtn'),
        chatArea: document.getElementById('aiChatArea'),
        emptyState: document.getElementById('aiEmptyState'),
        emptyGreeting: document.getElementById('aiEmptyGreeting'),
        emptySubtitle: document.getElementById('aiEmptySubtitle'),
        transcript: document.getElementById('aiTranscript'),
        loading: document.getElementById('aiLoading'),
        form: document.getElementById('aiPromptForm'),
        input: document.getElementById('aiPromptInput'),
        submitBtn: document.getElementById('aiSubmitBtn'),
        ariaLive: document.getElementById('aiAriaLive'),
        insightsContainer: document.getElementById('aiInsightsContainer'),
        insightsCards: document.getElementById('aiInsightsCards'),
        insightsCount: document.getElementById('aiInsightsCount'),
        insightsRefreshBtn: document.getElementById('aiInsightsRefreshBtn'),
        tabAgentsBtn: document.getElementById('aiTabAgentsBtn'),
        tabHistoryBtn: document.getElementById('aiTabHistoryBtn'),
        agentsPanel: document.getElementById('aiAgentsPanel'),
        historyPanel: document.getElementById('aiHistoryPanel'),
        agentsList: document.getElementById('aiAgentsList'),
        headerAvatar: document.getElementById('aiHeaderAvatar'),
        headerName: document.getElementById('aiHeaderName'),
        headerDeptBadge: document.getElementById('aiHeaderDeptBadge'),
        headerDesc: document.getElementById('aiHeaderDesc'),
        manageAgentsBtn: document.getElementById('aiManageAgentsBtn'),
        createAgentSidebarBtn: document.getElementById('aiCreateAgentSidebarBtn')
    };

    const svgs = {
        trash: document.getElementById('aiSvgTrash').innerHTML,
        alert: document.getElementById('aiSvgAlert').innerHTML,
        link: document.getElementById('aiSvgLink').innerHTML,
        error: document.getElementById('aiSvgX').innerHTML
    };

    // State
    let state = {
        conversations: [],
        currentConversationId: null,
        selectedAgentId: null,
        selectedSpecialistKey: null,
        selectedAgentName: '',
        isSubmitting: false,
        historyPage: 1,
        historyHasMore: true,
        loadingHistory: false,
        msgPage: 1,
        msgHasMore: true,
        loadingMessages: false,
        insights: [],
        loadingInsights: false,
        agents: @json($agents ?? [])
    };

    // --- Toast Notification Helper ---
    function showAIToast(message, type = 'error') {
        let toastContainer = document.getElementById('aiToastContainer');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'aiToastContainer';
            toastContainer.style.cssText = 'position: fixed; top: 20px; right: 20px; z-index: 99999; max-width: 400px; width: 100%;';
            document.body.appendChild(toastContainer);
        }
        const bgClass = type === 'success' ? 'bg-success text-white' : (type === 'warning' ? 'bg-warning text-dark' : 'bg-danger text-white');
        const toast = document.createElement('div');
        toast.className = `shadow rounded ${bgClass} p-3 mb-2 d-flex align-items-center justify-content-between`;
        toast.style.transition = 'opacity 0.3s ease';

        const msgDiv = document.createElement('div');
        msgDiv.className = 'flex-grow-1 fs-6';
        msgDiv.appendChild(document.createTextNode(message));

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn text-white border-0 shadow-none p-0 ms-3';
        closeBtn.style.fontSize = '14px';
        closeBtn.textContent = '✕';
        closeBtn.setAttribute('aria-label', i18n.close);
        closeBtn.addEventListener('click', () => toast.remove());

        toast.appendChild(msgDiv);
        toast.appendChild(closeBtn);
        toastContainer.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    }

    // --- Core Network functions ---
    async function apiRequest(endpoint, method = 'GET', body = null) {
        const options = {
            method,
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        };
        if (body) options.body = JSON.stringify(body);

        try {
            const response = await fetch(apiBase + endpoint, options);
            const data = await response.json().catch(() => null);
            
            if (!response.ok) {
                let errorMsg = i18n.unexpectedError;
                if (response.status === 422 && data && data.errors) {
                    const firstKey = Object.keys(data.errors)[0];
                    errorMsg = data.errors[firstKey][0];
                } else if (response.status === 429) {
                    errorMsg = i18n.tooManyRequests;
                } else if (response.status === 403 || response.status === 401) {
                    errorMsg = i18n.permissionDenied;
                } else if (response.status === 419) {
                    errorMsg = i18n.sessionExpired;
                } else if (data && data.error) {
                    errorMsg = data.error;
                } else if (response.status >= 500) {
                    errorMsg = i18n.serverError;
                }
                throw new Error(errorMsg);
            }
            return data;
        } catch (error) {
            if (error.message === 'Failed to fetch' || error.message.includes('NetworkError')) {
                throw new Error(i18n.networkError);
            }
            throw error;
        }
    }

    function announce(msg) {
        elements.ariaLive.textContent = '';
        setTimeout(() => elements.ariaLive.textContent = msg, 50);
    }

    function scrollToBottom() {
        elements.chatArea.scrollTo({ top: elements.chatArea.scrollHeight, behavior: 'smooth' });
    }

    const intentLabels = new Map();
    document.querySelectorAll('.ai-suggestion-btn[data-intent]').forEach(btn => {
        const spanEl = btn.querySelector('span');
        const labelText = spanEl ? spanEl.textContent.trim() : btn.textContent.trim();
        intentLabels.set('intent:' + btn.getAttribute('data-intent'), labelText);
    });

    function humanizePrompt(value) {
        return intentLabels.get(value) || value;
    }

    // --- Agent Selection & Persona UI ---
    function selectAgent(agent) {
        if (!agent) return;
        state.selectedAgentId = agent.id;
        state.selectedSpecialistKey = agent.capability_key;
        state.selectedAgentName = agent.name;

        // Update active class in sidebar
        document.querySelectorAll('.ai-agent-card').forEach(card => {
            if (String(card.getAttribute('data-agent-id')) === String(agent.id)) {
                card.classList.add('active');
            } else {
                card.classList.remove('active');
            }
        });

        // Update header bar
        if (elements.headerAvatar) {
            elements.headerAvatar.textContent = agent.initials || agent.name.substring(0, 2).toUpperCase();
        }
        if (elements.headerName) {
            elements.headerName.textContent = agent.name;
        }
        if (elements.headerDeptBadge) {
            elements.headerDeptBadge.textContent = agent.department || agent.capability_key;
        }
        if (elements.headerDesc) {
            elements.headerDesc.textContent = agent.description || i18n.specialistReady;
        }

        // Update empty state greeting
        if (elements.emptyGreeting) {
            elements.emptyGreeting.textContent = i18n.chatWith.replace(':name', agent.name);
        }
        if (elements.emptySubtitle) {
            elements.emptySubtitle.textContent = agent.description || i18n.specialistPrompt.replace(':department', agent.department);
        }

        // Filter empty state suggestion groups
        const groups = document.querySelectorAll('.ai-suggestion-group');
        groups.forEach(grp => {
            const grpSpec = grp.getAttribute('data-specialist');
            if (grpSpec === agent.capability_key || grpSpec === 'business') {
                grp.style.display = '';
            } else {
                grp.style.display = 'none';
            }
        });

        // Close mobile drawer on selection
        closeDrawer();
    }

    function initAgentCardListeners() {
        document.querySelectorAll('.ai-agent-card').forEach(card => {
            card.addEventListener('click', () => {
                const id = parseInt(card.getAttribute('data-agent-id'), 10);
                const agent = state.agents.find(a => a.id === id) || {
                    id: id,
                    name: card.getAttribute('data-agent-name'),
                    capability_key: card.getAttribute('data-capability'),
                    department: card.getAttribute('data-agent-dept'),
                    description: card.getAttribute('data-agent-desc'),
                    initials: card.querySelector('.ai-agent-avatar') ? card.querySelector('.ai-agent-avatar').textContent : 'AI'
                };
                selectAgent(agent);
                if (state.currentConversationId) {
                    startNewChat();
                }
            });
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    card.click();
                }
            });
        });
    }
    initAgentCardListeners();

    // Select first agent by default
    if (state.agents && state.agents.length > 0) {
        selectAgent(state.agents[0]);
    }

    // --- Sidebar Tabs Switcher ---
    if (elements.tabAgentsBtn && elements.tabHistoryBtn) {
        elements.tabAgentsBtn.addEventListener('click', () => {
            elements.tabAgentsBtn.classList.add('active');
            elements.tabAgentsBtn.setAttribute('aria-selected', 'true');
            elements.tabHistoryBtn.classList.remove('active');
            elements.tabHistoryBtn.setAttribute('aria-selected', 'false');
            elements.agentsPanel.style.display = 'flex';
            elements.historyPanel.style.display = 'none';
        });

        elements.tabHistoryBtn.addEventListener('click', () => {
            elements.tabHistoryBtn.classList.add('active');
            elements.tabHistoryBtn.setAttribute('aria-selected', 'true');
            elements.tabAgentsBtn.classList.remove('active');
            elements.tabAgentsBtn.setAttribute('aria-selected', 'false');
            elements.agentsPanel.style.display = 'none';
            elements.historyPanel.style.display = 'flex';
            if (state.conversations.length === 0 && !state.loadingHistory) {
                loadHistory();
            }
        });
    }

    // --- History Functions ---
    function renderHistoryList(append = false) {
        if (!append) elements.historyList.innerHTML = '';
        
        state.conversations.forEach(conv => {
            if (document.getElementById('conv-' + conv.id)) return;

            const item = document.createElement('div');
            item.className = 'ai-history-item';
            item.id = 'conv-' + conv.id;
            item.setAttribute('role', 'listitem');
            item.tabIndex = 0;
            if (conv.id === state.currentConversationId) {
                item.classList.add('active');
            }
            
            const title = document.createElement('div');
            title.className = 'ai-history-item-title';
            title.appendChild(document.createTextNode(humanizePrompt(conv.title) || i18n.conversation));
            
            const delBtn = document.createElement('button');
            delBtn.className = 'ai-history-item-delete';
            delBtn.setAttribute('aria-label', i18n.deleteConversation);
            delBtn.innerHTML = svgs.trash;
            delBtn.addEventListener('click', async (e) => {
                e.stopPropagation();
                const confirmed = await SaleProConfirm.open({ message: i18n.confirmDelete });
                if (confirmed) {
                    await deleteConversation(conv.id);
                }
            });

            item.appendChild(title);
            item.appendChild(delBtn);
            
            item.addEventListener('click', () => loadConversation(conv.id));
            item.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') loadConversation(conv.id);
            });
            
            elements.historyList.appendChild(item);
        });

        const existingLoadMore = document.getElementById('aiLoadMoreHist');
        if (existingLoadMore) existingLoadMore.remove();

        if (state.historyHasMore) {
            const loadMore = document.createElement('div');
            loadMore.className = 'ai-history-load-more';
            loadMore.textContent = i18n.loadMore;
            loadMore.id = 'aiLoadMoreHist';
            loadMore.addEventListener('click', loadHistory);
            elements.historyList.appendChild(loadMore);
        }
    }

    async function loadHistory() {
        if (state.loadingHistory || !state.historyHasMore) return;
        state.loadingHistory = true;
        try {
            const data = await apiRequest(`?page=${state.historyPage}`);
            if (data && data.data) {
                if (state.historyPage === 1) state.conversations = [];
                state.conversations = state.conversations.concat(data.data);
                state.historyHasMore = data.current_page < data.last_page;
                state.historyPage++;
                renderHistoryList(state.historyPage > 2);
            }
        } catch (e) {
            console.error('Failed to load history', e);
        } finally {
            state.loadingHistory = false;
        }
    }

    async function loadConversation(id) {
        if (state.currentConversationId === id) return;
        
        state.currentConversationId = id;
        state.msgPage = 1;
        state.msgHasMore = true;
        elements.transcript.innerHTML = '';
        elements.emptyState.style.display = 'none';
        elements.loading.style.display = 'flex';
        
        document.querySelectorAll('.ai-history-item').forEach(i => i.classList.remove('active'));
        const activeItem = document.getElementById('conv-' + id);
        if (activeItem) activeItem.classList.add('active');

        try {
            const data = await apiRequest(`/${id}?page=${state.msgPage}`);
            if (data && data.conversation) {
                if (data.conversation.agent) {
                    selectAgent(data.conversation.agent);
                } else if (elements.headerName) {
                    elements.headerName.textContent = data.conversation.title || i18n.assistant;
                }

                const rawMessages = data.messages && data.messages.data ? data.messages.data : [];
                const chronologicalMessages = [...rawMessages].reverse();

                chronologicalMessages.forEach(msg => {
                    const el = window.renderAIMessage(msg.role, msg.content, msg.response_type, msg.metadata, svgs, i18n);
                    elements.transcript.appendChild(el);
                });

                scrollToBottom();
                announce(i18n.conversationLoaded);
            }
        } catch (e) {
            showAIToast(i18n.failedLoadMessages + ': ' + e.message, 'error');
            startNewChat();
        } finally {
            elements.loading.style.display = 'none';
            closeDrawer();
        }
    }

    function startNewChat() {
        state.currentConversationId = null;
        elements.transcript.innerHTML = '';
        elements.emptyState.style.display = 'block';
        document.querySelectorAll('.ai-history-item').forEach(i => i.classList.remove('active'));
        if (state.agents && state.agents.length > 0 && state.selectedAgentId) {
            const cur = state.agents.find(a => a.id === state.selectedAgentId);
            if (cur) selectAgent(cur);
        }
        elements.input.value = '';
        elements.input.style.height = '48px';
        elements.input.focus();
        announce(i18n.newChatStarted);
        closeDrawer();
    }

    if (elements.newChatBtn) elements.newChatBtn.addEventListener('click', startNewChat);
    if (elements.headerNewChatBtn) elements.headerNewChatBtn.addEventListener('click', startNewChat);

    async function deleteConversation(id) {
        try {
            await apiRequest(`/${id}`, 'DELETE');
            state.conversations = state.conversations.filter(c => c.id !== id);
            renderHistoryList();
            if (state.currentConversationId === id) {
                startNewChat();
            }
        } catch (e) {
            showAIToast(i18n.failedDelete + ': ' + e.message, 'error');
        }
    }

    // --- Chips & Suggestions ---
    const questionsApiUrl = "{{ route('ai-assistant.questions.index') }}";
    const urlParams = new URLSearchParams(window.location.search);
    const currentPageContext = urlParams.get('page') || 'dashboard';
    const chipsBar = document.getElementById('aiChipsBar');

    function registerIntentLabel(intent, label) {
        if (intent && label) {
            intentLabels.set(intent.startsWith('intent:') ? intent : 'intent:' + intent, label);
        }
    }

    function renderChips(suggestions) {
        if (!chipsBar) return;
        chipsBar.innerHTML = '';
        if (!suggestions || suggestions.length === 0) {
            chipsBar.style.display = 'none';
            return;
        }
        chipsBar.style.display = 'flex';
        chipsBar.scrollLeft = 0;
        suggestions.forEach(item => {
            registerIntentLabel(item.id, item.label);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ai-chip';
            btn.setAttribute('data-intent', item.id);
            btn.setAttribute('data-label', item.label);
            btn.textContent = item.label;
            btn.addEventListener('click', () => {
                submitPrompt('intent:' + item.id, item.label);
            });
            chipsBar.appendChild(btn);
        });
    }

    async function loadPageSuggestions(pageName) {
        try {
            const res = await fetch(`${questionsApiUrl}?page=${encodeURIComponent(pageName)}`, {
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            });
            if (res.ok) {
                const data = await res.json();
                if (data && Array.isArray(data.suggestions)) {
                    renderChips(data.suggestions);
                }
            }
        } catch (e) {
            console.error('Failed to load page suggestions', e);
        }
    }

    // --- Insights Feed ---
    const insightsApiUrl = "{{ route('ai-assistant.insights.index') }}";

    async function loadInsights() {
        if (!elements.insightsContainer) return;
        state.loadingInsights = true;
        try {
            const res = await fetch(insightsApiUrl, {
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            });
            if (res.ok) {
                const data = await res.json();
                if (data && Array.isArray(data.data) && data.data.length > 0) {
                    state.insights = data.data;
                    renderInsights(data.data);
                } else {
                    elements.insightsContainer.style.display = 'none';
                }
            } else {
                elements.insightsContainer.style.display = 'none';
            }
        } catch (e) {
            console.error('Failed to load proactive insights', e);
            elements.insightsContainer.style.display = 'none';
        } finally {
            state.loadingInsights = false;
        }
    }

    function renderInsights(insights) {
        if (!elements.insightsContainer || !elements.insightsCards) return;
        elements.insightsCards.innerHTML = '';
        if (elements.insightsCount) elements.insightsCount.textContent = insights.length;

        insights.forEach(item => {
            const card = document.createElement('div');
            card.className = `ai-insight-card severity-${item.severity || 'info'}`;

            const topRow = document.createElement('div');
            topRow.className = 'ai-insight-card-top';

            const sevBadge = document.createElement('span');
            const severity = item.severity || 'info';
            const severityLabels = {
                critical: i18n.severityCritical,
                warning: i18n.severityWarning,
                attention: i18n.severityAttention,
                info: i18n.severityInfo
            };
            sevBadge.className = `ai-insight-severity-badge severity-badge-${severity}`;
            sevBadge.textContent = severityLabels[severity] || severity;

            const specBadge = document.createElement('span');
            specBadge.className = 'ai-insight-specialist-badge';
            specBadge.textContent = item.specialist || '';

            topRow.appendChild(sevBadge);
            topRow.appendChild(specBadge);
            card.appendChild(topRow);

            const headline = document.createElement('div');
            headline.className = 'ai-insight-headline';
            headline.appendChild(document.createTextNode(item.headline || ''));
            card.appendChild(headline);

            const summary = document.createElement('div');
            summary.className = 'ai-insight-summary';
            summary.appendChild(document.createTextNode(item.summary || ''));
            card.appendChild(summary);

            if (item.action_intent || item.suggested_action) {
                const actionBtn = document.createElement('button');
                actionBtn.type = 'button';
                actionBtn.className = 'ai-insight-action-btn';
                actionBtn.textContent = item.suggested_action || i18n.takeAction;
                const promptToSubmit = item.action_intent ? 'intent:' + item.action_intent : item.suggested_action;
                actionBtn.addEventListener('click', () => {
                    submitPrompt(promptToSubmit, item.suggested_action);
                });
                card.appendChild(actionBtn);
            }

            elements.insightsCards.appendChild(card);
        });

        elements.insightsContainer.style.display = 'block';
    }

    if (elements.insightsRefreshBtn) {
        elements.insightsRefreshBtn.addEventListener('click', loadInsights);
    }


    // --- Prompt Submission ---
    async function submitPrompt(promptPayload, displayPrompt = null) {
        if (!promptPayload.trim() || state.isSubmitting) return;

        const currentId = state.currentConversationId;
        const displayText = displayPrompt || promptPayload;

        // Setup UI
        state.isSubmitting = true;
        elements.input.value = '';
        elements.input.disabled = true;
        elements.submitBtn.disabled = true;
        elements.emptyState.style.display = 'none';
        elements.loading.style.display = 'flex';

        const msgUser = window.renderAIMessage('user', displayText, 'text', null, svgs, i18n);
        elements.transcript.appendChild(msgUser);
        scrollToBottom();
        announce(i18n.generating);

        try {
            let endpoint = currentId ? `/${currentId}/prompt` : '';
            const reqBody = {
                prompt: promptPayload,
                display_prompt: displayText
            };
            if (currentPageContext) {
                reqBody.page_context = { page: currentPageContext };
            }
            if (state.selectedAgentId) {
                reqBody.agent_id = state.selectedAgentId;
            }
            if (state.selectedSpecialistKey) {
                reqBody.specialist = state.selectedSpecialistKey;
            }

            const data = await apiRequest(endpoint, 'POST', reqBody);

            if (state.currentConversationId !== currentId && state.currentConversationId !== null) {
                return;
            }

            if (!currentId) {
                state.currentConversationId = data.conversation.id;
                if (data.conversation.agent) {
                    selectAgent(data.conversation.agent);
                }
                state.conversations.unshift(data.conversation);
                renderHistoryList();
            }

            const responseObj = data.response;
            const msgAssistant = window.renderAIMessage(
                'assistant',
                responseObj.text_summary,
                responseObj.response_type,
                responseObj.payload,
                svgs,
                i18n
            );
            elements.transcript.appendChild(msgAssistant);
            scrollToBottom();
            announce(i18n.responseGenerated);
        } catch (error) {
            const msgError = window.renderAIError(error.message, svgs, i18n);
            elements.transcript.appendChild(msgError);
            scrollToBottom();
            announce(i18n.error + ': ' + error.message);
        } finally {
            state.isSubmitting = false;
            elements.loading.style.display = 'none';
            elements.input.disabled = false;
            elements.submitBtn.disabled = false;
            elements.input.focus();
        }
    }

    elements.form.addEventListener('submit', (e) => {
        e.preventDefault();
        submitPrompt(elements.input.value);
    });

    elements.input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            elements.form.dispatchEvent(new Event('submit'));
        }
    });

    elements.input.addEventListener('input', () => {
        elements.input.style.height = '48px';
        elements.input.style.height = Math.min(elements.input.scrollHeight, 150) + 'px';
    });

    document.querySelectorAll('.ai-suggestion-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const intent = btn.getAttribute('data-intent');
            const spanEl = btn.querySelector('span');
            const labelText = spanEl ? spanEl.textContent.trim() : btn.textContent.trim();
            submitPrompt('intent:' + intent, labelText);
        });
    });

    // --- Mobile Drawer Helpers ---
    function openDrawer() {
        elements.sidebar.classList.add('open');
        elements.overlay.classList.add('open');
        elements.overlay.setAttribute('aria-hidden', 'false');
        elements.drawerBtn.setAttribute('aria-expanded', 'true');
    }
    function closeDrawer() {
        elements.sidebar.classList.remove('open');
        elements.overlay.classList.remove('open');
        elements.overlay.setAttribute('aria-hidden', 'true');
        elements.drawerBtn.setAttribute('aria-expanded', 'false');
    }
    elements.drawerBtn.addEventListener('click', openDrawer);
    elements.overlay.addEventListener('click', closeDrawer);

    // Specialist tab filtering in empty state
    const specialistTabs = document.querySelectorAll('.ai-specialist-tab');
    specialistTabs.forEach(tab => {
        tab.addEventListener('click', () => {
            specialistTabs.forEach(t => {
                t.classList.remove('active');
                t.setAttribute('aria-selected', 'false');
            });
            tab.classList.add('active');
            tab.setAttribute('aria-selected', 'true');

            const selectedSpecialist = tab.getAttribute('data-specialist');
            const groups = document.querySelectorAll('.ai-suggestion-group');
            groups.forEach(grp => {
                const grpSpec = grp.getAttribute('data-specialist');
                if (selectedSpecialist === 'all' || !grpSpec || grpSpec === selectedSpecialist) {
                    grp.style.display = '';
                } else {
                    grp.style.display = 'none';
                }
            });
        });
    });

    // --- Agent Management CRUD (If authorized) ---
    if (canManageAgents) {
        async function loadAgentsTable() {
            try {
                const res = await fetch(agentsApiBase, {
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data && Array.isArray(data.data)) {
                        state.agents = data.data.filter(a => a.is_enabled);
                        renderAgentsTable(data.data);
                        renderAgentsSidebar(state.agents);
                    }
                }
            } catch (e) {
                console.error('Failed to load agents', e);
            }
        }

        function renderAgentsSidebar(activeAgents) {
            if (!elements.agentsList) return;
            elements.agentsList.innerHTML = '';
            activeAgents.forEach((agent, idx) => {
                const card = document.createElement('div');
                card.className = `ai-agent-card ${String(agent.id) === String(state.selectedAgentId) || (!state.selectedAgentId && idx === 0) ? 'active' : ''}`;
                card.setAttribute('data-agent-id', agent.id);
                card.setAttribute('data-capability', agent.capability_key);
                card.setAttribute('data-agent-name', agent.name);
                card.setAttribute('data-agent-avatar', agent.avatar || '');
                card.setAttribute('data-agent-dept', agent.department || '');
                card.setAttribute('data-agent-desc', agent.description || '');
                card.setAttribute('role', 'listitem');
                card.tabIndex = 0;

                const avatar = document.createElement('div');
                avatar.className = 'ai-agent-avatar';
                avatar.textContent = agent.initials || agent.name.substring(0, 2).toUpperCase();

                const info = document.createElement('div');
                info.className = 'ai-agent-info';

                const nameRow = document.createElement('div');
                nameRow.className = 'ai-agent-name-row';

                const nameSpan = document.createElement('span');
                nameSpan.className = 'ai-agent-name';
                nameSpan.appendChild(document.createTextNode(agent.name));

                const dot = document.createElement('span');
                dot.className = `ai-status-dot ${agent.is_enabled ? '' : 'inactive'}`;
                dot.setAttribute('title', agent.is_enabled ? i18n.active : i18n.inactive);

                nameRow.appendChild(nameSpan);
                nameRow.appendChild(dot);

                const deptDiv = document.createElement('div');
                deptDiv.className = 'ai-agent-dept';
                deptDiv.appendChild(document.createTextNode(agent.department || agent.capability_key));

                info.appendChild(nameRow);
                info.appendChild(deptDiv);

                card.appendChild(avatar);
                card.appendChild(info);

                card.addEventListener('click', () => {
                    selectAgent(agent);
                    if (state.currentConversationId) {
                        startNewChat();
                    }
                });

                elements.agentsList.appendChild(card);
            });
        }

        function renderAgentsTable(allAgents) {
            const tbody = document.getElementById('aiAgentsTableBody');
            if (!tbody) return;
            tbody.innerHTML = '';

            allAgents.forEach(agent => {
                const tr = document.createElement('tr');

                // Avatar
                const tdAvatar = document.createElement('td');
                const avCircle = document.createElement('div');
                avCircle.className = 'ai-agent-avatar';
                avCircle.style.width = '30px';
                avCircle.style.height = '30px';
                avCircle.style.fontSize = '0.75rem';
                avCircle.textContent = agent.initials || agent.name.substring(0, 2).toUpperCase();
                tdAvatar.appendChild(avCircle);
                tr.appendChild(tdAvatar);

                // Name
                const tdName = document.createElement('td');
                tdName.className = 'font-weight-bold';
                tdName.appendChild(document.createTextNode(agent.name));
                tr.appendChild(tdName);

                // Department
                const tdDept = document.createElement('td');
                const deptBadge = document.createElement('span');
                deptBadge.className = 'ai-dept-badge';
                deptBadge.appendChild(document.createTextNode(agent.department || agent.capability_key));
                tdDept.appendChild(deptBadge);
                tr.appendChild(tdDept);

                // Status & Toggle
                const tdStatus = document.createElement('td');
                const statusBadge = document.createElement('span');
                statusBadge.className = `badge ${agent.is_enabled ? 'badge-success' : 'badge-secondary'} mr-2`;
                statusBadge.textContent = agent.is_enabled ? i18n.active : i18n.inactive;
                tdStatus.appendChild(statusBadge);

                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = `btn btn-xs ${agent.is_enabled ? 'btn-outline-warning' : 'btn-outline-success'}`;
                toggleBtn.style.fontSize = '0.75rem';
                toggleBtn.style.padding = '2px 6px';
                toggleBtn.textContent = agent.is_enabled ? i18n.disable : i18n.enable;
                toggleBtn.addEventListener('click', async () => {
                    await toggleAgentStatus(agent.id);
                });
                tdStatus.appendChild(toggleBtn);
                tr.appendChild(tdStatus);

                // Actions
                const tdActions = document.createElement('td');
                tdActions.className = 'text-right';

                const editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'btn btn-sm btn-outline-info mr-1';
                editBtn.style.padding = '2px 8px';
                editBtn.textContent = i18n.edit;
                editBtn.addEventListener('click', () => {
                    openEditAgentModal(agent);
                });

                const deleteBtn = document.createElement('button');
                deleteBtn.type = 'button';
                deleteBtn.className = 'btn btn-sm btn-outline-danger';
                deleteBtn.style.padding = '2px 8px';
                deleteBtn.textContent = i18n.delete;
                deleteBtn.addEventListener('click', async () => {
                    const confirmed = await SaleProConfirm.open({
                        message: i18n.deleteAgentConfirm.replace(':name', agent.name)
                    });
                    if (confirmed) {
                        await deleteAgent(agent.id);
                    }
                });

                tdActions.appendChild(editBtn);
                tdActions.appendChild(deleteBtn);
                tr.appendChild(tdActions);

                tbody.appendChild(tr);
            });
        }

        async function toggleAgentStatus(id) {
            try {
                const res = await fetch(`${agentsApiBase}/${id}/toggle-status`, {
                    method: 'PATCH',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || data.error || i18n.failedToggleAgent);
                }
                showAIToast(data.message || i18n.statusUpdated, 'success');
                await loadAgentsTable();
            } catch (e) {
                showAIToast(e.message, 'error');
            }
        }

        async function deleteAgent(id) {
            try {
                const res = await fetch(`${agentsApiBase}/${id}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || data.error || i18n.failedDeleteAgent);
                }
                showAIToast(i18n.agentDeleted, 'success');
                await loadAgentsTable();
            } catch (e) {
                showAIToast(e.message, 'error');
            }
        }

        function openEditAgentModal(agent) {
            document.getElementById('aiEditAgentId').value = agent.id;
            document.getElementById('aiEditAgentName').value = agent.name;
            document.getElementById('aiEditAgentCapability').value = agent.capability_key;
            document.getElementById('aiEditAgentAvatar').value = agent.avatar || '';
            document.getElementById('aiEditAgentDesc').value = agent.description || '';
            document.getElementById('aiEditAgentActive').checked = !!agent.is_enabled;
            const errDiv = document.getElementById('aiEditAgentError');
            if (errDiv) {
                errDiv.style.display = 'none';
                errDiv.textContent = '';
            }
            openModal('aiEditAgentModal');
        }

        async function loadProviderSettings() {
            if (!canManageProviders) return;

            const errorBox = document.getElementById('aiProviderSettingsError');
            const successBox = document.getElementById('aiProviderSettingsSuccess');
            const statusBadge = document.getElementById('aiProviderStatusBadge');
            if (errorBox) { errorBox.style.display = 'none'; errorBox.textContent = ''; }
            if (successBox) { successBox.style.display = 'none'; successBox.textContent = ''; }

            try {
                const res = await fetch(providersApiBase, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || i18n.providerLoadFailed);

                const setting = (data.data || []).find(item => item.provider === 'openai') || null;
                const modelInput = document.getElementById('aiProviderModel');
                const apiKeyInput = document.getElementById('aiProviderApiKey');
                const enabledInput = document.getElementById('aiProviderEnabled');
                const keyHelp = document.getElementById('aiProviderKeyHelp');

                if (modelInput) modelInput.value = setting?.model || '';
                if (apiKeyInput) apiKeyInput.value = '';
                if (enabledInput) enabledInput.checked = !!setting?.is_enabled;
                if (keyHelp) keyHelp.textContent = setting?.has_api_key ? i18n.providerKeyConfigured : i18n.providerKeyMissing;
                if (statusBadge) {
                    statusBadge.textContent = setting?.is_enabled ? i18n.providerEnabled : i18n.providerDisabled;
                    statusBadge.className = `badge ${setting?.is_enabled ? 'badge-success' : 'badge-light border'}`;
                }
            } catch (err) {
                if (errorBox) { errorBox.textContent = err.message; errorBox.style.display = 'block'; }
                if (statusBadge) { statusBadge.textContent = i18n.error; statusBadge.className = 'badge badge-danger'; }
            }
        }

        const providerSettingsForm = document.getElementById('aiProviderSettingsForm');
        if (providerSettingsForm) {
            providerSettingsForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const errorBox = document.getElementById('aiProviderSettingsError');
                const successBox = document.getElementById('aiProviderSettingsSuccess');
                const saveBtn = document.getElementById('aiProviderSaveBtn');
                if (errorBox) { errorBox.style.display = 'none'; errorBox.textContent = ''; }
                if (successBox) { successBox.style.display = 'none'; successBox.textContent = ''; }

                const payload = {
                    model: (document.getElementById('aiProviderModel')?.value || '').trim(),
                    api_key: (document.getElementById('aiProviderApiKey')?.value || '').trim(),
                    is_enabled: !!document.getElementById('aiProviderEnabled')?.checked
                };

                if (saveBtn) saveBtn.disabled = true;
                try {
                    const res = await fetch(`${providersApiBase}/openai`, {
                        method: 'PUT',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        const validation = data.errors ? Object.values(data.errors).flat()[0] : null;
                        throw new Error(validation || data.message || i18n.providerSaveFailed);
                    }
                    if (successBox) { successBox.textContent = data.message || i18n.providerSaved; successBox.style.display = 'block'; }
                    await loadProviderSettings();
                } catch (err) {
                    if (errorBox) { errorBox.textContent = err.message; errorBox.style.display = 'block'; }
                } finally {
                    if (saveBtn) saveBtn.disabled = false;
                }
            });
        }

        // Open modals handlers
        if (elements.manageAgentsBtn) {
            elements.manageAgentsBtn.addEventListener('click', () => {
                if (canManageAgents) loadAgentsTable();
                if (canManageProviders) loadProviderSettings();
                openModal('aiManageAgentsModal');
            });
        }

        const openCreateFromManage = document.getElementById('aiOpenCreateModalFromManageBtn');
        if (openCreateFromManage) {
            openCreateFromManage.addEventListener('click', () => {
                closeModal('aiManageAgentsModal');
                const form = document.getElementById('aiCreateAgentForm');
                if (form) form.reset();
                const errDiv = document.getElementById('aiCreateAgentError');
                if (errDiv) { errDiv.style.display = 'none'; errDiv.textContent = ''; }
                openModal('aiCreateAgentModal');
            });
        }

        if (elements.createAgentSidebarBtn) {
            elements.createAgentSidebarBtn.addEventListener('click', () => {
                const form = document.getElementById('aiCreateAgentForm');
                if (form) form.reset();
                const errDiv = document.getElementById('aiCreateAgentError');
                if (errDiv) { errDiv.style.display = 'none'; errDiv.textContent = ''; }
                openModal('aiCreateAgentModal');
            });
        }

        // Create Agent Form Submit
        const createAgentForm = document.getElementById('aiCreateAgentForm');
        if (createAgentForm) {
            createAgentForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const errDiv = document.getElementById('aiCreateAgentError');
                if (errDiv) errDiv.style.display = 'none';

                const payload = {
                    name: document.getElementById('aiNewAgentName').value.trim(),
                    capability_key: document.getElementById('aiNewAgentCapability').value,
                    avatar: document.getElementById('aiNewAgentAvatar').value.trim(),
                    description: document.getElementById('aiNewAgentDesc').value.trim(),
                    is_enabled: document.getElementById('aiNewAgentActive').checked ? 1 : 0
                };

                try {
                    const res = await fetch(agentsApiBase, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        let errMsg = data.message || (data.errors ? Object.values(data.errors)[0][0] : i18n.validationFailed);
                        throw new Error(errMsg);
                    }
                    closeModal('aiCreateAgentModal');
                    createAgentForm.reset();
                    showAIToast(i18n.agentCreated, 'success');
                    await loadAgentsTable();
                    if (data.data) {
                        selectAgent(data.data);
                    }
                } catch (err) {
                    if (errDiv) {
                        errDiv.textContent = err.message;
                        errDiv.style.display = 'block';
                    } else {
                        showAIToast(err.message, 'error');
                    }
                }
            });
        }

        // Edit Agent Form Submit
        const editAgentForm = document.getElementById('aiEditAgentForm');
        if (editAgentForm) {
            editAgentForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const errDiv = document.getElementById('aiEditAgentError');
                if (errDiv) errDiv.style.display = 'none';

                const id = document.getElementById('aiEditAgentId').value;
                const payload = {
                    name: document.getElementById('aiEditAgentName').value.trim(),
                    capability_key: document.getElementById('aiEditAgentCapability').value,
                    avatar: document.getElementById('aiEditAgentAvatar').value.trim(),
                    description: document.getElementById('aiEditAgentDesc').value.trim(),
                    is_enabled: document.getElementById('aiEditAgentActive').checked ? 1 : 0
                };

                try {
                    const res = await fetch(`${agentsApiBase}/${id}`, {
                        method: 'PUT',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        let errMsg = data.message || (data.errors ? Object.values(data.errors)[0][0] : i18n.validationFailed);
                        throw new Error(errMsg);
                    }
                    closeModal('aiEditAgentModal');
                    showAIToast(i18n.agentUpdated, 'success');
                    await loadAgentsTable();
                    if (data.data && String(data.data.id) === String(state.selectedAgentId)) {
                        selectAgent(data.data);
                    }
                } catch (err) {
                    if (errDiv) {
                        errDiv.textContent = err.message;
                        errDiv.style.display = 'block';
                    } else {
                        showAIToast(err.message, 'error');
                    }
                }
            });
        }
    }

    // Initial render of chips from controller, or fetch for current page
    @if(!empty($initialSuggestions))
        renderChips(@json(array_map(fn($q) => $q->toArray(), $initialSuggestions)));
    @endif
    if (currentPageContext !== 'dashboard') {
        loadPageSuggestions(currentPageContext);
    }

    // Init
    loadHistory();
    loadInsights();
    elements.input.focus();
});
</script>
@endsection
