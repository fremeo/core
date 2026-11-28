{block name="body" append}
{if !$D.R.WorkspaceFragment|default:false}
	<div class="workspace-layout">
		<nav class="workspace-navigation">{block name="workspace_navigation"}{/block}</nav>
		<div class="workspace-main">
{/if}
			<div class="content-wrapper"{if $D.R.WorkspaceFragment|default:false} data-workspace-fragment{/if}>
				<div class="inner-frame">{block name="inner_body"}{/block}</div>
				<div id="footer">{block name="inner_footer"}{/block}</div>
			</div>
{if !$D.R.WorkspaceFragment|default:false}
			<div id="workspace-action-bar" class="bg-body-tertiary p-2 d-flex flex-wrap align-items-center gap-2">
				<div id="workspace-action-buttons" class="d-none gap-2">
					<button id="workspace-action-ok" type="submit" form="save" class="btn btn-primary btn-sm">{i18n module="fremeo/core" key="admin_action_ok"}</button>
					<button id="workspace-action-cancel" type="button" class="btn btn-outline-secondary btn-sm">{i18n module="fremeo/core" key="admin_action_cancel"}</button>
				</div>
				<div id="workspace-action-extra" class="d-flex flex-wrap align-items-center gap-2 ms-auto"></div>
				{capture assign="workspaceSaveError"}{i18n module="fremeo/core" key="admin_action_error"}{/capture}
				{capture assign="workspaceModalOk"}{i18n module="fremeo/core" key="admin_action_ok"}{/capture}
				{capture assign="workspaceLoadError"}{i18n module="fremeo/core" key="admin_load_error"}{/capture}
				<span id="workspace-action-messages" hidden data-error="{$workspaceSaveError|escape}" data-load-error="{$workspaceLoadError|escape}" data-ok="{$workspaceModalOk|escape}"></span>
			</div>
		</div>
	</div>
{/if}
{/block}
