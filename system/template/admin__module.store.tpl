{block name="inner_body"}
    {if !$D.R.ComposerAvailable}<div class="alert alert-warning">{i18n key="module_unavailable"}</div>{/if}
    {*Todo: Eine Suche diese Packgist Classe verwendet um passende Module mit de Tag frfemeo zu suchen. Es muss ein Sch-text box sein und eine ausgabe der treffer*}
    <form method="post">
        <input type="hidden" name="R[Action]" value='search'>
        <div class="mb-3">
            <label for="searchQuery" class="form-label">{i18n key="store_search_label"}</label>
            {capture assign="storeSearchPlaceholder"}{i18n key="store_search_placeholder"}{/capture}
            <input type="text" class="form-control" id="searchQuery" name="R[Search]" value="{$D.R.Search|escape}" placeholder="{$storeSearchPlaceholder|escape}">
        </div>
        <button type="submit" class="btn btn-primary">{i18n key="store_search"}</button>
    </form>

    {if $D.R.ComposerOutput}
        <div class="alert mt-3 {if $D.R.ComposerOutput.success}alert-success{else}alert-danger{/if}">
            <pre class="mb-0" style="white-space:pre-wrap;">{$D.R.ComposerOutput.output|escape}</pre>
        </div>
    {/if}


    <table class="table table-striped mt-3">
        <thead>
            <tr>
                <th scope="col">{i18n key="user_name"}</th>
                <th scope="col">{i18n key="module_heading_description"}</th>
                <th scope="col">{i18n key="module_version"}</th>
                <th scope="col">{i18n key="store_action"}</th>
            </tr>
        </thead>
        <tbody>
            {foreach $D.R.Module.D|default:[] as $module}
            <tr>
                <td>{$module['name']|escape}</td>
                <td>{$module['description']|escape}</td>
                <td>{$module['version_latest']|escape}</td>
                <td>
                {if $module['installed']}
                    <span class="badge text-bg-secondary">{i18n key="store_installed"} {$module['installed_version']|escape}</span>
                {else}
                    {capture assign="storeConfirm"}{i18n key="store_install_confirm" values=['name' => $module['name']]}{/capture}
                    <form method="post" class="d-inline" data-confirm="{$storeConfirm|escape}" onsubmit="return confirm(this.dataset.confirm)">
                        <input type="hidden" name="R[Action]" value="install">
                        <input type="hidden" name="R[Search]" value="{$D.R.Search|escape}">
                        <input type="hidden" name="R[Module][Id]" value="{$module['name']|escape}">
                        <button type="submit" class="btn btn-success btn-sm"{if !$D.R.ComposerAvailable} disabled{/if}>{i18n key="store_install"}</button>
                    </form>
                {/if}
                </td>
            </tr>
            {/foreach}
        </tbody>
    </table>

{/block}