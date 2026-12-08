<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

/**
 * Renders an interactive, XSS-safe multi-format HTML documentation UI
 * with built-in Postman v2.1 and OpenAPI 3.1.0 export buttons.
 */
final class DocumentationRenderer
{
    public function renderResponse(
        string $apiPath = 'app/api',
        string $title = 'GEMVC API Documentation',
        string $urlPrefix = '',
    ): DocumentationHtmlResponse {
        $docs = (new ApiDocGenerator($apiPath, $urlPrefix))->generate();
        return new DocumentationHtmlResponse($this->renderHtml($docs, $title));
    }

    /**
     * @param array<string, array<string, mixed>> $docs
     */
    public function renderHtml(array $docs, string $title = 'GEMVC API Documentation'): string
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $flags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
        $docJson = json_encode($docs, $flags) ?: '{}';
        $openApiJson = json_encode(OpenApiExporter::export($docs, $title), $flags) ?: '{}';
        $postmanJson = json_encode(PostmanExporter::export($docs, $title), $flags) ?: '{}';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$safeTitle}</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;min-height:100vh}
aside{width:280px;background:#1e293b;border-right:1px solid #334155;padding:16px;overflow-y:auto}
main{flex:1;padding:24px;overflow-y:auto}
h1{font-size:1.1rem;margin:0 0 12px}
.actions{display:flex;gap:8px;margin-bottom:16px}
button{background:#2563eb;color:#fff;border:0;border-radius:6px;padding:6px 10px;cursor:pointer;font-size:.8rem}
button.secondary{background:#475569}
.svc{margin-bottom:12px}
.svc-title{font-weight:600;padding:6px 8px;cursor:pointer;border-radius:4px;background:#334155}
.ep{padding:6px 10px;cursor:pointer;display:flex;gap:8px;align-items:center;border-radius:4px;margin-top:4px;font-size:.88rem}
.ep:hover{background:#334155}
.badge{font-size:.7rem;font-weight:700;padding:2px 6px;border-radius:4px;background:#0ea5e9;color:#0f172a}
.badge-stream{background:#a855f7;color:#fff}
.badge-bin{background:#f59e0b;color:#0f172a}
.badge-mime{background:#1e293b;color:#94a3b8;border:1px solid #475569}
pre{background:#020617;padding:14px;border-radius:8px;overflow:auto;border:1px solid #334155}
table{width:100%;border-collapse:collapse;margin:8px 0 16px}
th,td{text-align:left;padding:8px;border-bottom:1px solid #334155;font-size:.9rem}
</style>
</head>
<body>
<aside>
  <h1>{$safeTitle}</h1>
  <div class="actions">
    <button onclick="downloadJson(postmanData,'api_postman_collection.json')">Postman</button>
    <button class="secondary" onclick="downloadJson(openApiData,'openapi.json')">OpenAPI 3.1</button>
  </div>
  <div id="nav"></div>
</aside>
<main id="content"><p>Select an endpoint from the sidebar.</p></main>
<script>
const docsData = {$docJson};
const openApiData = {$openApiJson};
const postmanData = {$postmanJson};

function esc(v){return String(v??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
function downloadJson(obj,name){const b=new Blob([JSON.stringify(obj,null,2)],{type:'application/json'});const u=URL.createObjectURL(b);const a=document.createElement('a');a.href=u;a.download=name;document.body.appendChild(a);a.click();URL.revokeObjectURL(u);a.remove();}
function renderTable(title,params){if(!params||Object.keys(params).length===0)return '';let h='<h4>'+esc(title)+'</h4><table><tr><th>Parameter</th><th>Type</th><th>Required</th></tr>';for(const[k,p]of Object.entries(params)){h+='<tr><td>'+esc(k)+'</td><td>'+esc(p.type)+'</td><td>'+(p.required?'Yes':'No')+'</td></tr>';}return h+'</table>';}
function showEndpoint(svc,name){
  const ep=docsData[svc]?.endpoints?.[name];if(!ep)return;
  const mime=ep.response_media_type||'application/json';
  const badges='<span class="badge">'+esc(ep.method)+'</span> <span class="badge badge-mime">'+esc(mime)+'</span>'+(ep.response_is_streaming?' <span class="badge badge-stream">STREAM</span>':'')+(ep.response_is_binary?' <span class="badge badge-bin">BINARY</span>':'');
  let params=renderTable('URL Parameters',ep.urlparams)+renderTable('GET Parameters',ep.get_parameters)+renderTable('Body Parameters',ep.parameters);
  if(ep.query_parameters){params+=renderTable('Filters (filter_by)',ep.query_parameters.filters)+renderTable('Search (find_like)',ep.query_parameters.search)+renderTable('Sort (sort_by)',ep.query_parameters.sort);}
  document.getElementById('content').innerHTML='<h2>'+badges+' '+esc(ep.url)+'</h2><p>'+esc(ep.description)+'</p><p><strong>Example:</strong> <code>'+esc(ep.example)+'</code></p><h3>Response Example ('+esc(ep.response_syntax||'json')+')</h3><pre><code>'+esc(ep.response||'No example')+'</code></pre><h3>Parameters</h3>'+(params||'<p>No parameters required</p>');
}
(function init(){
  const nav=document.getElementById('nav');
  let first=null;
  for(const[svc,data]of Object.entries(docsData)){
    const box=document.createElement('div');box.className='svc';
    box.innerHTML='<div class="svc-title">'+esc(svc)+'</div>';
    for(const[m,ep]of Object.entries(data.endpoints||{})){
      const row=document.createElement('div');row.className='ep';
      row.innerHTML='<span class="badge">'+esc(ep.method)+'</span><span>'+esc(m)+'</span>';
      row.onclick=()=>showEndpoint(svc,m);
      box.appendChild(row);
      if(!first)first=[svc,m];
    }
    nav.appendChild(box);
  }
  if(first)showEndpoint(first[0],first[1]);
})();
</script>
</body>
</html>
HTML;
    }
}
