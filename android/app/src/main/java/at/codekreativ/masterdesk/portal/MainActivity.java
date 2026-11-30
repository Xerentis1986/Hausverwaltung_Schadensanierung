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
import org.json.JSONObject;

public class MainActivity extends Activity {
    private WebView web;
    private ValueCallback<Uri[]> upload;
    private String origin="";
    private boolean demo=false;
    private static final int PICK=101;
    private final int navy=Color.rgb(16,42,73), blue=Color.rgb(23,101,211);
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
        TextView hint=new TextView(this);hint.setText("\nDomain Ihrer Hausverwaltung eingeben. Die App prüft die MasterDesk-Portal-API, bevor der Login angezeigt wird.\n");hint.setTextSize(16);l.addView(hint);
        EditText e=new EditText(this);e.setSingleLine(true);e.setInputType(android.text.InputType.TYPE_CLASS_TEXT|android.text.InputType.TYPE_TEXT_VARIATION_URI);e.setHint("verwaltung.example.at");e.setText(getPreferences(MODE_PRIVATE).getString("domain",""));l.addView(e);
        Button connect=new Button(this);connect.setText("Verbindung prüfen und anmelden");l.addView(connect);TextView status=new TextView(this);status.setTextColor(navy);l.addView(status);
        connect.setOnClickListener(v->{String raw=e.getText().toString();String url;
            try{url=normalize(raw);}catch(Exception ex){status.setText("Bitte eine gültige HTTPS-Domain eingeben.");return;}
            connect.setEnabled(false);status.setText("Verbindung wird geprüft …");
            new Thread(()->{String error=null;HttpURLConnection c=null;try{c=(HttpURLConnection)new URL(url+"/api/mobile/discovery").openConnection();c.setInstanceFollowRedirects(false);c.setConnectTimeout(10000);c.setReadTimeout(10000);if(c.getResponseCode()!=200)throw new Exception("Portal-API nicht erreichbar (HTTP "+c.getResponseCode()+")");try(InputStream in=c.getInputStream()){java.io.ByteArrayOutputStream buf=new java.io.ByteArrayOutputStream();byte[] block=new byte[2048];int count;while((count=in.read(block))!=-1){if(buf.size()+count>16384)throw new Exception("Ungültige Serverantwort");buf.write(block,0,count);}byte[] bytes=buf.toByteArray();JSONObject j=new JSONObject(new String(bytes,StandardCharsets.UTF_8));if(j.optInt("portal_api")!=1||!"MasterDesk pro".equals(j.optString("product")))throw new Exception("Keine kompatible MasterDesk-Portal-API");}}catch(Exception x){error=x.getMessage();if(error==null)error="Verbindung fehlgeschlagen";}finally{if(c!=null)c.disconnect();}String result=error;runOnUiThread(()->{connect.setEnabled(true);if(result!=null){status.setText(result);return;}getPreferences(MODE_PRIVATE).edit().putString("domain",url).apply();open(url,false);});}).start();
        });
        Button offline=new Button(this);offline.setText("Offline-Produktdemo öffnen");offline.setOnClickListener(v->open("",true));l.addView(offline);
        TextView f=new TextView(this);f.setText("\nDemo: Rolle auswählen, Passwort demo. Keine echte Serververbindung.\nEntwickelt von Codekreativ · www.codekreativ.at");f.setTextColor(navy);l.addView(f);
    }
    private String normalize(String s)throws Exception{s=s.trim();if(!s.contains("://"))s="https://"+s;URI u=new URI(s);if(!"https".equalsIgnoreCase(u.getScheme())||u.getHost()==null||u.getUserInfo()!=null||u.getQuery()!=null||u.getFragment()!=null||!(u.getPath().isEmpty()||u.getPath().equals("/")))throw new Exception();return "https://"+u.getHost()+(u.getPort()>0?":"+u.getPort():"");}
    private boolean allowed(Uri u){if(demo)return "file".equals(u.getScheme())&&u.getPath()!=null&&u.getPath().startsWith("/android_asset/");try{return "https".equals(u.getScheme())&&normalize("https://"+u.getEncodedAuthority()).equals(origin);}catch(Exception e){return false;}}
    private void open(String url,boolean local){origin=url;demo=local;LinearLayout shell=new LinearLayout(this);shell.setOrientation(LinearLayout.VERTICAL);Button change=new Button(this);change.setText(local?"← Verbindung / Demo verlassen":"← Server wechseln · "+Uri.parse(url).getHost());change.setOnClickListener(v->{CookieManager.getInstance().removeAllCookies(x->{});setup();});shell.addView(change);web=new WebView(this);shell.addView(web,new LinearLayout.LayoutParams(-1,0,1));setContentView(shell);
        WebSettings s=web.getSettings();s.setJavaScriptEnabled(true);s.setDomStorageEnabled(true);s.setAllowFileAccess(false);s.setAllowContentAccess(true);s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);s.setJavaScriptCanOpenWindowsAutomatically(false);CookieManager.getInstance().setAcceptThirdPartyCookies(web,false);
        web.setWebViewClient(new WebViewClient(){@Override public boolean shouldOverrideUrlLoading(WebView w,WebResourceRequest r){return !allowed(r.getUrl());}@Override public void onReceivedSslError(WebView w,SslErrorHandler h,android.net.http.SslError error){h.cancel();Toast.makeText(MainActivity.this,"TLS-Zertifikat ungültig",Toast.LENGTH_LONG).show();}});
        web.setWebChromeClient(new WebChromeClient(){@Override public boolean onShowFileChooser(WebView w,ValueCallback<Uri[]> cb,FileChooserParams p){if(upload!=null)upload.onReceiveValue(null);upload=cb;try{Intent i=new Intent(Intent.ACTION_OPEN_DOCUMENT);i.setType("*/*");i.addCategory(Intent.CATEGORY_OPENABLE);i.putExtra(Intent.EXTRA_ALLOW_MULTIPLE,true);i.putExtra(Intent.EXTRA_MIME_TYPES,new String[]{"image/*","application/pdf","text/plain"});startActivityForResult(i,PICK);return true;}catch(Exception e){upload.onReceiveValue(null);upload=null;return false;}}});
        web.setDownloadListener((link,ua,disposition,mime,length)->{if(!allowed(Uri.parse(link))||local){Toast.makeText(this,"Lokale Demo: Dokumente im Browser exportieren.",Toast.LENGTH_LONG).show();return;}try{DownloadManager.Request r=new DownloadManager.Request(Uri.parse(link));String cookies=CookieManager.getInstance().getCookie(link);if(cookies!=null)r.addRequestHeader("Cookie",cookies);r.setMimeType(mime);r.setTitle("MasterDesk-Unterlage");r.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);r.setDestinationInExternalFilesDir(this,android.os.Environment.DIRECTORY_DOWNLOADS,URLUtil.guessFileName(link,disposition,mime));((DownloadManager)getSystemService(Context.DOWNLOAD_SERVICE)).enqueue(r);}catch(Exception ex){Toast.makeText(this,"Download nicht möglich",Toast.LENGTH_LONG).show();}});
        web.loadUrl(local?"file:///android_asset/demo.html#offline":origin+"/mobile");
    }
    @Override protected void onActivityResult(int r,int c,Intent d){super.onActivityResult(r,c,d);if(r!=PICK||upload==null)return;Uri[] a=null;if(c==RESULT_OK&&d!=null){if(d.getClipData()!=null){a=new Uri[d.getClipData().getItemCount()];for(int i=0;i<a.length;i++)a[i]=d.getClipData().getItemAt(i).getUri();}else if(d.getData()!=null)a=new Uri[]{d.getData()};}upload.onReceiveValue(a);upload=null;}
    private void handleBack(){if(web!=null&&web.canGoBack())web.goBack();else if(web!=null)setup();else finish();}
    @Override @SuppressWarnings("deprecation") public void onBackPressed(){handleBack();}
    @Override protected void onDestroy(){if(web!=null)web.destroy();super.onDestroy();}
}
