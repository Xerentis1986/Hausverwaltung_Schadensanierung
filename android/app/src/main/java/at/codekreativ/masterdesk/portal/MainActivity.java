package at.codekreativ.masterdesk.portal;

import android.app.Activity;
import android.app.DownloadManager;
import android.os.Build;
import android.os.Bundle;
import android.content.Intent;
import android.content.Context;
import android.net.Uri;
import android.window.OnBackInvokedDispatcher;
import android.webkit.*;
import android.widget.*;
import android.view.*;
import android.graphics.Color;
import java.net.URL;
import java.net.HttpURLConnection;
import java.net.URI;
import java.io.InputStream;
import java.nio.charset.StandardCharsets;
import java.util.Locale;
import org.json.JSONObject;

public class MainActivity extends Activity {
    static final String DEFAULT_PORTAL = "https://codekreativ.at/Hausverwaltung";
    private WebView web;
    private ValueCallback<Uri[]> upload;
    private String origin="";
    private boolean demo=false;
    private boolean pendingAuto=true;
    private static final int PICK=101;
    private final int navy=Color.rgb(16,42,73);
    @Override public void onCreate(Bundle b){
        super.onCreate(b);
        if(Build.VERSION.SDK_INT>=Build.VERSION_CODES.TIRAMISU){
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(OnBackInvokedDispatcher.PRIORITY_DEFAULT,this::handleBack);
        }
        setup();
    }
    private void setup(){
        if(web!=null){web.stopLoading();web.destroy();web=null;}
        LinearLayout l=new LinearLayout(this);l.setOrientation(LinearLayout.VERTICAL);l.setPadding(40,44,40,32);l.setBackgroundColor(Color.rgb(240,244,249));
        ScrollView sc=new ScrollView(this);sc.addView(l);setContentView(sc);
        TextView t=new TextView(this);t.setText("MasterDesk pro\nHAUSVERWALTUNG · PORTALE");t.setTextSize(25);t.setTextColor(navy);l.addView(t);
        TextView hint=new TextView(this);hint.setText("\nStandardportal ist die Hausverwaltung von Codekreativ. Die App prüft die Adresse per HTTPS und öffnet sie direkt.\n");hint.setTextSize(16);l.addView(hint);
        EditText e=new EditText(this);e.setSingleLine(true);e.setInputType(android.text.InputType.TYPE_CLASS_TEXT|android.text.InputType.TYPE_TEXT_VARIATION_URI);e.setHint(DEFAULT_PORTAL);
        String saved=getPreferences(MODE_PRIVATE).getString("domain","");
        e.setText(saved==null||saved.isEmpty()?DEFAULT_PORTAL:saved);
        l.addView(e);
        Button connect=new Button(this);connect.setText("Portal öffnen");l.addView(connect);TextView status=new TextView(this);status.setTextColor(navy);l.addView(status);
        connect.setOnClickListener(v->beginConnect(e,connect,status));
        Button offline=new Button(this);offline.setText("Offline-Produktdemo öffnen");offline.setOnClickListener(v->open("",true));l.addView(offline);
        TextView f=new TextView(this);f.setText("\nDie Offline-Demo bleibt auf dem Gerät und nutzt keine Serververbindung.\nEntwickelt von Codekreativ · www.codekreativ.at");f.setTextColor(navy);l.addView(f);
        if(pendingAuto){pendingAuto=false;beginConnect(e,connect,status);}
    }
    private void beginConnect(EditText e,Button connect,TextView status){
        String url;
        try{url=normalize(e.getText().toString());}catch(Exception ex){status.setText("Bitte eine gültige HTTPS-Adresse eingeben.");return;}
        connect.setEnabled(false);status.setText("Verbindung wird geprüft …");
        boolean rooted=isHostRoot(url);
        new Thread(()->{
            String error=null;
            try{probe(url,rooted);}catch(Exception x){error=x.getMessage();if(error==null||error.isEmpty())error="Verbindung fehlgeschlagen";}
            String result=error;String openUrl=url;
            runOnUiThread(()->{
                if(isFinishing())return;
                connect.setEnabled(true);
                if(result!=null){status.setText(result);return;}
                getPreferences(MODE_PRIVATE).edit().putString("domain",openUrl).apply();
                open(openUrl,false);
            });
        }).start();
    }
    private void probe(String base,boolean hostRoot)throws Exception{
        String target=hostRoot?base+"/api/mobile/discovery":base;
        HttpURLConnection c=null;
        try{
            c=hostRoot?openOnce(target):openOnSite(target,hostOf(base));
            int code=c.getResponseCode();
            if(code!=200)throw new Exception("Portal nicht erreichbar (HTTP "+code+")");
            if(!hostRoot&&!samePortal(base,c.getURL().toString()))throw new Exception("Weiterleitung außerhalb des Portals");
            int limit=hostRoot?16384:8192;
            byte[] bytes;try(InputStream in=c.getInputStream()){bytes=readLimit(in,limit);}
            if(hostRoot){
                JSONObject j=new JSONObject(new String(bytes,StandardCharsets.UTF_8));
                if(j.optInt("portal_api")!=1||!"MasterDesk pro".equals(j.optString("product")))throw new Exception("Keine kompatible MasterDesk-Portal-API");
                return;
            }
            String head=new String(bytes,StandardCharsets.UTF_8);
            String type=c.getContentType()==null?"":c.getContentType().toLowerCase(Locale.ROOT);
            boolean html=type.contains("text/html")||head.toLowerCase(Locale.ROOT).contains("<!doctype")||head.toLowerCase(Locale.ROOT).contains("<html");
            if(!html||!head.contains("MasterDesk"))throw new Exception("Keine MasterDesk-Hausverwaltung an dieser Adresse");
        }finally{if(c!=null)c.disconnect();}
    }
    private HttpURLConnection openOnce(String target)throws Exception{
        HttpURLConnection c=(HttpURLConnection)new URL(target).openConnection();
        c.setInstanceFollowRedirects(false);c.setConnectTimeout(10000);c.setReadTimeout(10000);
        return c;
    }
    private HttpURLConnection openOnSite(String start,String expectedHost)throws Exception{
        String current=start;
        for(int i=0;i<5;i++){
            HttpURLConnection c=(HttpURLConnection)new URL(current).openConnection();
            c.setInstanceFollowRedirects(false);c.setConnectTimeout(10000);c.setReadTimeout(15000);
            int code=c.getResponseCode();
            if(code>=300&&code<400){
                String loc=c.getHeaderField("Location");c.disconnect();
                if(loc==null||loc.isEmpty())throw new Exception("Weiterleitung ohne Ziel");
                URL next=new URL(new URL(current),loc);
                if(!"https".equalsIgnoreCase(next.getProtocol())||next.getUserInfo()!=null||!sameSite(next.getHost(),expectedHost))throw new Exception("Weiterleitung außerhalb des Portals");
                current=next.toString();
                continue;
            }
            return c;
        }
        throw new Exception("Zu viele Weiterleitungen");
    }
    static String normalize(String s)throws Exception{
        s=s.trim();if(!s.contains("://"))s="https://"+s;
        URI u=new URI(s);
        String path=u.getPath()==null?"":u.getPath();
        String raw=u.getRawPath()==null?"":u.getRawPath();
        if(!"https".equalsIgnoreCase(u.getScheme())||u.getHost()==null||u.getHost().isEmpty()||u.getUserInfo()!=null||u.getQuery()!=null||u.getFragment()!=null||raw.contains(".."))throw new Exception();
        if(path.endsWith("/")&&path.length()>1)path=path.substring(0,path.length()-1);
        if(path.equals("/"))path="";
        return "https://"+u.getHost()+(u.getPort()>0?":"+u.getPort():"")+path;
    }
    static boolean isHostRoot(String base){try{String path=new URI(base).getPath();return path==null||path.isEmpty()||path.equals("/");}catch(Exception e){return false;}}
    private String hostOf(String base)throws Exception{String host=new URI(base).getHost();if(host==null)throw new Exception();return host;}
    static boolean sameSite(String host,String expected){
        if(host==null||expected==null)return false;
        host=host.toLowerCase(Locale.ROOT);expected=expected.toLowerCase(Locale.ROOT);
        String apex=expected.startsWith("www.")?expected.substring(4):expected;
        return !apex.isEmpty()&&(host.equals(apex)||host.equals("www."+apex));
    }
    static boolean samePortal(String base,String candidate){
        try{
            URI b=new URI(base);URI c=new URI(candidate);
            if(!"https".equalsIgnoreCase(c.getScheme())||c.getUserInfo()!=null||!sameSite(c.getHost(),b.getHost()))return false;
            String basePath=b.getPath()==null?"":b.getPath();
            String path=c.getPath()==null?"":c.getPath();
            if(basePath.isEmpty()||basePath.equals("/"))return true;
            return path.equals(basePath)||path.startsWith(basePath+"/");
        }catch(Exception e){return false;}
    }
    private boolean allowed(Uri u){
        if(demo)return u!=null&&"file".equals(u.getScheme())&&u.getPath()!=null&&u.getPath().startsWith("/android_asset/");
        if(u==null)return false;
        return samePortal(origin,u.toString());
    }
    private byte[] readLimit(InputStream in,int max)throws Exception{
        java.io.ByteArrayOutputStream buf=new java.io.ByteArrayOutputStream();
        byte[] block=new byte[2048];int count;
        while((count=in.read(block))!=-1&&buf.size()<max){buf.write(block,0,Math.min(count,max-buf.size()));}
        return buf.toByteArray();
    }
    private void open(String url,boolean local){
        origin=url;demo=local;
        LinearLayout shell=new LinearLayout(this);shell.setOrientation(LinearLayout.VERTICAL);
        Button change=new Button(this);
        String label=local?"← Verbindung / Demo verlassen":"← Portal wechseln · "+shortLabel(url);
        change.setText(label);
        change.setOnClickListener(v->{CookieManager.getInstance().removeAllCookies(x->{});setup();});
        shell.addView(change);
        web=new WebView(this);shell.addView(web,new LinearLayout.LayoutParams(-1,0,1));setContentView(shell);
        WebSettings s=web.getSettings();s.setJavaScriptEnabled(true);s.setDomStorageEnabled(true);s.setAllowFileAccess(false);s.setAllowContentAccess(true);s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);s.setJavaScriptCanOpenWindowsAutomatically(false);
        s.setUseWideViewPort(true);s.setLoadWithOverviewMode(true);s.setSupportZoom(true);s.setBuiltInZoomControls(true);s.setDisplayZoomControls(false);
        CookieManager.getInstance().setAcceptThirdPartyCookies(web,false);
        web.setWebViewClient(new WebViewClient(){@Override public boolean shouldOverrideUrlLoading(WebView w,WebResourceRequest r){return !allowed(r.getUrl());}@Override public void onReceivedSslError(WebView w,SslErrorHandler h,android.net.http.SslError error){h.cancel();Toast.makeText(MainActivity.this,"TLS-Zertifikat ungültig",Toast.LENGTH_LONG).show();}});
        web.setWebChromeClient(new WebChromeClient(){@Override public boolean onShowFileChooser(WebView w,ValueCallback<Uri[]> cb,FileChooserParams p){if(upload!=null)upload.onReceiveValue(null);upload=cb;try{Intent i=new Intent(Intent.ACTION_OPEN_DOCUMENT);i.setType("*/*");i.addCategory(Intent.CATEGORY_OPENABLE);i.putExtra(Intent.EXTRA_ALLOW_MULTIPLE,true);i.putExtra(Intent.EXTRA_MIME_TYPES,new String[]{"image/*","application/pdf","text/plain"});startActivityForResult(i,PICK);return true;}catch(Exception e){upload.onReceiveValue(null);upload=null;return false;}}});
        web.setDownloadListener((link,ua,disposition,mime,length)->{if(!allowed(Uri.parse(link))||local){Toast.makeText(this,"Download nur aus dem verbundenen Portal.",Toast.LENGTH_LONG).show();return;}try{DownloadManager.Request r=new DownloadManager.Request(Uri.parse(link));String cookies=CookieManager.getInstance().getCookie(link);if(cookies!=null)r.addRequestHeader("Cookie",cookies);r.setMimeType(mime);r.setTitle("MasterDesk-Unterlage");r.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);r.setDestinationInExternalFilesDir(this,android.os.Environment.DIRECTORY_DOWNLOADS,URLUtil.guessFileName(link,disposition,mime));((DownloadManager)getSystemService(Context.DOWNLOAD_SERVICE)).enqueue(r);}catch(Exception ex){Toast.makeText(this,"Download nicht möglich",Toast.LENGTH_LONG).show();}});
        web.loadUrl(local?"file:///android_asset/demo.html#offline":startUrl(url));
    }
    private String startUrl(String base){return isHostRoot(base)?base+"/mobile":base;}
    private String shortLabel(String url){try{URI u=new URI(url);return u.getHost()+(u.getPath()==null?"":u.getPath());}catch(Exception e){return url;}}
    @Override protected void onActivityResult(int r,int c,Intent d){super.onActivityResult(r,c,d);if(r!=PICK||upload==null)return;Uri[] a=null;if(c==RESULT_OK&&d!=null){if(d.getClipData()!=null){a=new Uri[d.getClipData().getItemCount()];for(int i=0;i<a.length;i++)a[i]=d.getClipData().getItemAt(i).getUri();}else if(d.getData()!=null)a=new Uri[]{d.getData()};}upload.onReceiveValue(a);upload=null;}
    private void handleBack(){if(web!=null&&web.canGoBack())web.goBack();else if(web!=null)setup();else finish();}
    @Override @SuppressWarnings("deprecation") public void onBackPressed(){handleBack();}
    @Override protected void onDestroy(){if(web!=null)web.destroy();super.onDestroy();}
}
