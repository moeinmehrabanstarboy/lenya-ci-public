package com.colortown.app;

import android.app.Activity;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.speech.tts.TextToSpeech;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.GridLayout;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;
import java.util.Locale;

public class MainActivity extends Activity {
    private static final int INK = Color.rgb(33, 37, 75);
    private static final int PURPLE = Color.rgb(104, 78, 230);
    private static final int[] SWATCH = {
        Color.rgb(50, 112, 244), Color.rgb(240, 65, 87), Color.rgb(255, 190, 48),
        Color.rgb(44, 177, 121), Color.rgb(153, 93, 196), Color.rgb(255, 255, 255),
        Color.rgb(39, 43, 59), Color.rgb(255, 133, 71), Color.rgb(108, 166, 218)
    };
    private static final String[] COLORS = {"Blue", "Red", "Yellow", "Green", "Purple", "White", "Black", "Orange", "Sky blue"};
    private static final String[] FA_COLORS = {"آبی", "قرمز", "زرد", "سبز", "بنفش", "سفید", "مشکی", "نارنجی", "آبی آسمانی"};
    private static final String[][] DISTRICTS = {
        {"Football field", "زمین فوتبال", "⚽", "🏃", "🥅"},
        {"Animal park", "پارک حیوانات", "🦁", "🐱", "🐶"},
        {"Vehicle street", "خیابان وسایل نقلیه", "🚗", "🚌", "🚂"},
        {"Fruit garden", "باغ میوه", "🍎", "🍌", "🍇"},
        {"Helpers town", "شهر شغل‌ها", "👩‍⚕️", "👨‍🍳", "👩‍🏫"},
        {"Food court", "شهر خوراکی‌ها", "🍕", "🍔", "🍦"},
        {"Sports club", "باشگاه ورزش", "⚽", "🏀", "🎾"},
        {"Space station", "ایستگاه فضایی", "🚀", "👩‍🚀", "🪐"},
        {"Family home", "خانه خانواده", "👨‍👩‍👧", "👩‍👦", "👨‍👧"},
        {"Green garden", "باغ سبز", "🌳", "🌻", "🦋"},
        {"Music street", "خیابان موسیقی", "🎸", "🥁", "🎹"},
        {"Party town", "شهر جشن", "🎁", "🎂", "🎈"}
    };
    private static final String[][] PARTS = {
        {"Shirt", "Shorts", "Shoes"}, {"Fur", "Paws", "Details"}, {"Body", "Windows", "Wheels"},
        {"Skin", "Inside", "Leaves"}, {"Uniform", "Buttons", "Shoes"}, {"Main color", "Topping", "Details"},
        {"Jersey", "Ball", "Shoes"}, {"Body", "Window", "Flames"}, {"Clothes", "Hair", "Shoes"},
        {"Leaves", "Petals", "Wings"}, {"Body", "Strings", "Details"}, {"Main color", "Ribbon", "Details"}
    };
    private static final String[] PEOPLE = {"Alex", "Sam", "Charlie"};

    private LinearLayout root;
    private TextToSpeech speech;
    private int unlocked = 0;
    private int selectedColor = -1;
    private int stage = 0;
    private int painted = 0;
    private int stars = 0;
    private boolean finished = false;
    private final boolean[][][] done = new boolean[12][3][3];
    private final int[][][] paintedColor = new int[12][3][3];

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(Color.rgb(245, 242, 255));
        getWindow().setNavigationBarColor(Color.rgb(245, 242, 255));
        getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR);
        android.content.SharedPreferences prefs = getSharedPreferences("colortown", MODE_PRIVATE);
        unlocked = prefs.getInt("unlocked", 0);
        stars = prefs.getInt("stars", 0);
        finished = prefs.getBoolean("finished", false);
        for (int s = 0; s < 12; s++) for (int c = 0; c < 3; c++) for (int p = 0; p < 3; p++) {
            String key = s + "_" + c + "_" + p;
            done[s][c][p] = prefs.getBoolean("done_" + key, false);
            paintedColor[s][c][p] = prefs.getInt("color_" + key, 0);
        }
        speech = new TextToSpeech(this, status -> { if (status == TextToSpeech.SUCCESS) speech.setLanguage(Locale.US); });
        showMap();
    }

    @Override protected void onDestroy() {
        if (speech != null) { speech.stop(); speech.shutdown(); }
        super.onDestroy();
    }

    private GradientDrawable shape(int color, int radius) {
        GradientDrawable d = new GradientDrawable(); d.setColor(color); d.setCornerRadius(radius); return d;
    }
    private TextView text(String value, int size, int color, boolean bold) {
        TextView t = new TextView(this); t.setText(value); t.setTextSize(size); t.setTextColor(color);
        if (bold) t.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        t.setGravity(Gravity.CENTER_VERTICAL); return t;
    }
    private Button button(String value, int bg, int fg) {
        Button b = new Button(this); b.setText(value); b.setTextColor(fg); b.setAllCaps(false);
        b.setTextSize(13); b.setBackground(shape(bg, 28)); b.setPadding(12, 8, 12, 8); return b;
    }
    private LinearLayout column() {
        LinearLayout l = new LinearLayout(this); l.setOrientation(LinearLayout.VERTICAL); l.setPadding(18, 14, 18, 20); return l;
    }
    private LinearLayout row() {
        LinearLayout l = new LinearLayout(this); l.setOrientation(LinearLayout.HORIZONTAL); l.setGravity(Gravity.CENTER_VERTICAL); return l;
    }
    private void begin(String title, String subtitle) {
        root = column(); root.setBackgroundColor(Color.rgb(245, 242, 255));
        TextView heading = text("🎨  ColorTown", 25, PURPLE, true); root.addView(heading);
        root.addView(text(title, 21, INK, true)); root.addView(text(subtitle, 13, Color.rgb(103, 105, 132), false));
        View gap = new View(this); root.addView(gap, new LinearLayout.LayoutParams(1, 10));
        ScrollView scroll = new ScrollView(this); scroll.setFillViewport(true); scroll.addView(root);
        setContentView(scroll);
    }
    private void showMap() {
        begin("Paint • Learn • Play", "۱۲ محله رنگارنگ، هر محله سه شخصیت تازه");
        TextView score = text("⭐ " + stars + "   ·   محله‌های بازشده: " + (unlocked + 1) + "/12", 15, INK, true);
        score.setPadding(14, 14, 14, 14); score.setBackground(shape(Color.WHITE, 24)); root.addView(score);
        for (int i = 0; i < DISTRICTS.length; i++) {
            final int index = i;
            LinearLayout card = row(); card.setBackground(shape(Color.WHITE, 24)); card.setPadding(14, 10, 14, 10);
            TextView icon = text(DISTRICTS[i][2], 30, INK, true); card.addView(icon, new LinearLayout.LayoutParams(58, 60));
            LinearLayout words = new LinearLayout(this); words.setOrientation(LinearLayout.VERTICAL);
            words.addView(text((i + 1) + ". " + DISTRICTS[i][0], 15, INK, true));
            words.addView(text(DISTRICTS[i][1] + "  ·  ۳ شخصیت", 12, Color.GRAY, false));
            card.addView(words, new LinearLayout.LayoutParams(0, -2, 1));
            TextView lock = text(i <= unlocked ? (i < unlocked ? "✓" : "▶") : "🔒", 20, PURPLE, true);
            card.addView(lock); card.setOnClickListener(v -> {
                if (index > unlocked) { Toast.makeText(this, "اول محله قبلی را کامل کن!", Toast.LENGTH_SHORT).show(); return; }
                stage = index; showLesson();
            });
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2); lp.setMargins(0, 7, 0, 7); root.addView(card, lp);
        }
        TextView tip = text("هر سه شخصیت را رنگ کن تا یک مرحله کامل شود. برای هر قسمت، رنگ درست را انتخاب کن.", 13, INK, false);
        tip.setPadding(14, 16, 14, 16); tip.setBackground(shape(Color.rgb(232, 226, 255), 20)); root.addView(tip);
    }

    private int target(int character, int part) { return (stage * 2 + character * 3 + part * 2) % COLORS.length; }
    private void showLesson() {
        selectedColor = -1;
        painted = 0;
        for (int c = 0; c < 3; c++) for (int p = 0; p < 3; p++) if (done[stage][c][p]) painted++;
        begin("Level " + (stage + 1) + " · " + DISTRICTS[stage][0], DISTRICTS[stage][1] + "  |  رنگ‌آمیزی هر سه شخصیت");
        Button back = button("←  محله‌ها", Color.rgb(226, 220, 255), PURPLE);
        back.setOnClickListener(v -> showMap()); root.addView(back);
        TextView prompt = text("یک رنگ را انتخاب کن، سپس روی بخش هم‌رنگ شخصیت بزن.", 14, INK, true);
        prompt.setPadding(12, 14, 12, 14); root.addView(prompt);
        for (int c = 0; c < 3; c++) addCharacter(c);
        root.addView(text("رنگ‌ها · Colors", 16, INK, true));
        GridLayout palette = new GridLayout(this); palette.setColumnCount(3);
        for (int i = 0; i < COLORS.length; i++) {
            final int colorIndex = i;
            Button swatch = button("●  " + COLORS[i] + "\n" + FA_COLORS[i], SWATCH[i], i == 5 ? INK : Color.WHITE);
            swatch.setOnClickListener(v -> { selectedColor = colorIndex; Toast.makeText(this, COLORS[colorIndex], Toast.LENGTH_SHORT).show(); });
            GridLayout.LayoutParams lp = new GridLayout.LayoutParams(); lp.width = 0; lp.columnSpec = GridLayout.spec(GridLayout.UNDEFINED, 1f); lp.setMargins(4, 4, 4, 4); palette.addView(swatch, lp);
        }
        root.addView(palette);
        TextView progress = text("پیشرفت مرحله: " + painted + "/9", 15, PURPLE, true); progress.setPadding(0, 14, 0, 14); root.addView(progress);
        if (painted == 9) {
            Button next = button(stage == 11 ? "🏆  بازی تمام شد!" : "مرحله بعدی  →", Color.rgb(47, 183, 122), Color.WHITE);
            next.setOnClickListener(v -> {
                if (stage == 11) { if (!finished) { stars += 3; finished = true; getSharedPreferences("colortown", MODE_PRIVATE).edit().putInt("stars", stars).putBoolean("finished", true).apply(); } showMap(); }
                else { unlocked = Math.max(unlocked, stage + 1); stars += 3; getSharedPreferences("colortown", MODE_PRIVATE).edit().putInt("unlocked", unlocked).putInt("stars", stars).apply(); stage++; showLesson(); }
            }); root.addView(next);
        }
    }

    private void addCharacter(int character) {
        LinearLayout card = column(); card.setPadding(14, 10, 14, 14); card.setBackground(shape(Color.WHITE, 24));
        LinearLayout top = row();
        top.addView(text(DISTRICTS[stage][character + 2], 34, INK, true));
        LinearLayout title = new LinearLayout(this); title.setOrientation(LinearLayout.VERTICAL); title.setPadding(12, 0, 0, 0);
        title.addView(text(PEOPLE[character] + " · " + (character + 1), 16, INK, true));
        title.addView(text(done[stage][character][0] && done[stage][character][1] && done[stage][character][2] ? "✓ Complete" : "Color this character", 12, Color.GRAY, false));
        top.addView(title); card.addView(top);
        for (int part = 0; part < 3; part++) {
            final int p = part;
            int color = paintedColor[stage][character][part];
            int expected = target(character, part);
            Button area = button((done[stage][character][part] ? "✓ " : "＋  ") + PARTS[stage][part] + "  ·  " + (done[stage][character][part] ? COLORS[color] : COLORS[expected]), done[stage][character][part] ? SWATCH[color] : Color.rgb(239, 241, 249), done[stage][character][part] && color != 5 ? Color.WHITE : INK);
            area.setOnClickListener(v -> {
                if (done[stage][character][p]) return;
                if (selectedColor < 0) { Toast.makeText(this, "اول یک رنگ انتخاب کن", Toast.LENGTH_SHORT).show(); return; }
                int expectedColor = target(character, p);
                if (selectedColor != expectedColor) { Toast.makeText(this, "دوباره امتحان کن · Try again", Toast.LENGTH_SHORT).show(); return; }
                done[stage][character][p] = true; paintedColor[stage][character][p] = selectedColor; painted++;
                stars++;
                String key = stage + "_" + character + "_" + p;
                getSharedPreferences("colortown", MODE_PRIVATE).edit()
                    .putBoolean("done_" + key, true).putInt("color_" + key, selectedColor)
                    .putInt("stars", stars).apply();
                if (speech != null) speech.speak(COLORS[selectedColor], TextToSpeech.QUEUE_FLUSH, null, "color-word");
                showLesson();
            });
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2); lp.setMargins(0, 5, 0, 0); card.addView(area, lp);
        }
        LinearLayout.LayoutParams cp = new LinearLayout.LayoutParams(-1, -2); cp.setMargins(0, 7, 0, 7); root.addView(card, cp);
    }
}
